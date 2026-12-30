<?php
declare(strict_types=1);

namespace AguaSinCal;

use PDO;

/**
 * Tareas diarias sin necesidad de cron:
 *  1. Copia de seguridad de la base de datos en datos/backups (se conservan 14 días).
 *  2. Anonimización de leads antiguos (24 meses; lista de espera 12 meses).
 *  3. Purga de los registros de límite de intentos.
 *  4. Solicitudes a empresas que no han confirmado su email a tiempo (ver Esperas).
 *  5. Aviso por email al titular si se han registrado errores.
 *
 * Y cada 10 minutos, los avisos de solicitudes que no salieron (ver Entregas).
 *
 * siToca() se llama al final de cada petición PHP y solo trabaja una vez cada 24 h.
 * scripts/cron-diario.php sigue disponible por si se prefiere un cron del hosting.
 */
final class Mantenimiento
{
    public const INTERVALO = 86400;
    public const DIAS_COPIAS = 14;
    public const INTERVALO_REINTENTOS = 600;

    public function __construct(private readonly App $app)
    {
    }

    /** Ejecuta las tareas si han pasado 24 h desde la última vez. Nunca lanza excepciones. */
    public function siToca(int $ahora): ?array
    {
        return $this->cada('mantenimiento', self::INTERVALO, $ahora, fn () => $this->ejecutar($ahora));
    }

    /** Vuelve a mandar los avisos de solicitudes que fallaron, como mucho cada 10 minutos. Nunca lanza excepciones. */
    public function reintentarSiToca(int $ahora): ?array
    {
        return $this->cada('reintentos', self::INTERVALO_REINTENTOS, $ahora, fn () => ['reintentadas' => $this->app->entregas()->reintentar($ahora)]);
    }

    /** Ejecuta la tarea si ha pasado el intervalo y no la está haciendo ya otra petición. */
    private function cada(string $nombre, int $intervalo, int $ahora, callable $tarea): ?array
    {
        $marca = $this->app->datos . '/' . $nombre . '.marca';
        if (is_file($marca) && filemtime($marca) > $ahora - $intervalo) {
            return null;
        }
        if (!is_dir($this->app->datos)) {
            return null;
        }
        $f = @fopen($marca, 'c+');
        if ($f === false) {
            return null;
        }
        try {
            if (!flock($f, LOCK_EX | LOCK_NB)) {
                return null; // otra petición lo está haciendo ahora
            }
            $ultima = (int) stream_get_contents($f);
            if ($ultima > $ahora - $intervalo) {
                return null;
            }
            $resultado = $tarea();
            ftruncate($f, 0);
            rewind($f);
            fwrite($f, (string) $ahora);
            fflush($f);
            touch($marca, $ahora);
            return $resultado;
        } catch (\Throwable $e) {
            error_log('[mantenimiento] ' . $e->getMessage());
            return null;
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
    }

    /** @return array{copia: string, anonimizados: int, intentos_purgados: int, esperas: int} */
    public function ejecutar(int $ahora): array
    {
        // Cada tarea por separado: si una falla (por ejemplo, no hay sitio para la copia), las demás se hacen igual.
        $hacer = function (string $nombre, callable $tarea, mixed $siFalla): mixed {
            try {
                return $tarea();
            } catch (\Throwable $e) {
                error_log('[mantenimiento] ' . $nombre . ': ' . $e->getMessage());
                return $siFalla;
            }
        };
        $resultado = [
            'copia' => $hacer('copia', fn () => $this->copiar($ahora), ''),
            'anonimizados' => $hacer('anonimizar', fn () => $this->app->leads()->anonimizarAntiguos($ahora), 0),
            'intentos_purgados' => $hacer('purgar', fn () => $this->app->limitador()->purgar($ahora - 86400), 0),
            'esperas' => $hacer('esperas', fn () => $this->app->esperas()->revisar($ahora), 0),
        ];
        $hacer('errores', fn () => $this->avisarErrores(), 0);
        return $resultado;
    }

    /** Un correo al titular con los errores nuevos del registro, si los hay. Devuelve cuántos. */
    public function avisarErrores(): int
    {
        $registro = $this->app->datos . '/logs/php-error.log';
        $visto = $this->app->datos . '/logs/revisado.txt';
        if (!is_file($registro)) {
            return 0;
        }
        clearstatcache(true, $registro);
        $tamano = (int) filesize($registro);
        // La primera vez solo se apunta por dónde va: lo antiguo no es una novedad.
        $desde = is_file($visto) ? (int) file_get_contents($visto) : $tamano;
        if ($desde > $tamano) {
            $desde = 0; // el registro se ha vaciado
        }
        $nuevo = $desde < $tamano ? (string) file_get_contents($registro, false, null, max($desde, $tamano - 200000), 200000) : '';
        $errores = preg_grep('/\[(aguasincal|correo|leads|mantenimiento|directorio)\]|PHP Fatal|PHP Parse/', explode("\n", $nuevo)) ?: [];
        if ($errores) {
            $texto = "La web ha registrado " . count($errores) . " errores desde la última revisión. Los últimos:\n\n"
                . implode("\n\n", array_map(fn ($l) => mb_strimwidth(mb_scrub($l), 0, 400, '…'), array_slice($errores, -10)))
                . "\n\nSi se repite, pásale este correo a quien lleva la web.\n";
            if (!$this->app->correo()->enviar((string) $this->app->local('leads_email', ''), '[AguaSinCal] Errores en la web', $texto)) {
                return 0; // mañana se vuelve a intentar con los mismos
            }
        }
        file_put_contents($visto, (string) $tamano);
        return count($errores);
    }

    private function copiar(int $ahora): string
    {
        $db = $this->app->db();
        $copia = '';
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $dir = $this->app->datos . '/backups';
            if (!is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            $copia = $dir . '/aguasincal-' . gmdate('Y-m-d', $ahora) . '.sqlite';
            if (!is_file($copia)) {
                // Con otro nombre hasta que está entera: una copia a medias no puede pasar por buena.
                @unlink($copia . '.parte');
                $db->exec('VACUUM INTO ' . $db->quote($copia . '.parte'));
                @chmod($copia . '.parte', 0600);
                rename($copia . '.parte', $copia);
            }
            // La fecha va en el nombre del archivo (no se usa la fecha de modificación, que cambia al restaurar o copiar).
            foreach (glob($dir . '/aguasincal-*.sqlite') ?: [] as $f) {
                $fecha = strtotime(substr(basename($f, '.sqlite'), strlen('aguasincal-')) . ' 00:00:00 UTC');
                if ($fecha !== false && $fecha < $ahora - self::DIAS_COPIAS * 86400) {
                    unlink($f);
                }
            }
        }
        return basename($copia);
    }
}
