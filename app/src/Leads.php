<?php
declare(strict_types=1);

namespace AguaSinCal;

use PDO;

final class Leads
{
    public const TIPOS_CLIENTE = [
        'particular' => 'Particular / vivienda',
        'empresa' => 'Empresa, oficina o local',
        'hosteleria' => 'Restaurante, bar u hotel',
        'comunidad' => 'Comunidad de vecinos / edificio',
    ];

    public const ESTADOS = [
        'nuevo' => 'Nuevo',
        'espera' => 'Lista de espera',
        'enviado' => 'Enviado al profesional',
        'valido' => 'Válido (facturable)',
        'invalido' => 'Inválido',
    ];

    public const MOTIVOS_INVALIDO = [
        'telefono' => 'Teléfono incorrecto o no contesta',
        'duplicado' => 'Duplicado',
        'fuera_zona' => 'Fuera de zona',
        'no_interesado' => 'No pidió presupuesto / broma',
        'profesional' => 'Es una empresa del sector',
        'otro' => 'Otro',
    ];

    /** Precio por lead que tiene ahora la empresa del lead (NULL si no se ha puesto). */
    private const PRECIO_EMPRESA = '(SELECT NULLIF(p.precio_lead, 0) FROM profesionales p WHERE p.id = leads.profesional_id)';

    public const MODALIDADES = ['compra' => 'Compra', 'alquiler' => 'Alquiler'];
    public const MIN_PALABRAS = 3;
    private const ENLACE = '~://|\bwww\.|<a\s~i';

    public function __construct(
        private readonly PDO $db,
        private readonly Provincias $provincias,
        private readonly array $servicios,
    ) {
    }

    /** Las comunidades de vecinos se enrutan como su propio servicio, sea cual sea el equipo pedido. */
    public static function servicioEfectivo(string $servicio, string $tipoCliente): string
    {
        return $tipoCliente === 'comunidad' ? 'comunidades' : $servicio;
    }

    /** Paso 1: servicio, CP y tipo de cliente. @return array{0: array, 1: array<string,string>} */
    public function validarPaso1(array $in): array
    {
        $datos = [
            'servicio' => (string) ($in['servicio'] ?? ''),
            'cp' => preg_replace('/\s+/', '', (string) ($in['cp'] ?? '')),
            'tipo_cliente' => (string) ($in['tipo'] ?? $in['tipo_cliente'] ?? 'particular'),
        ];
        $errores = [];
        if (!isset($this->servicios[$datos['servicio']])) {
            $errores['servicio'] = 'Elige qué necesitas.';
        }
        if (!isset(self::TIPOS_CLIENTE[$datos['tipo_cliente']])) {
            $errores['tipo_cliente'] = 'Elige el tipo de cliente.';
        }
        $provincia = $this->provincias->desdeCp($datos['cp']);
        if ($provincia === null) {
            $errores['cp'] = 'Escribe un código postal español de 5 cifras.';
        }
        $datos['provincia'] = $provincia;
        return [$datos, $errores];
    }

    /** Paso 2: datos de contacto. Incluye la validación del paso 1. @return array{0: array, 1: array<string,string>} */
    public function validarPaso2(array $in): array
    {
        [$datos, $errores] = $this->validarPaso1($in);
        $servicio = $this->servicios[$datos['servicio']] ?? null;

        $datos['nombre'] = self::linea($in['nombre'] ?? '', 80);
        $datos['telefono'] = self::normalizarTelefono((string) ($in['telefono'] ?? ''));
        $datos['email'] = mb_strtolower(trim((string) ($in['email'] ?? '')));
        $datos['municipio'] = self::linea($in['municipio'] ?? '', 80);
        $datos['mensaje'] = mb_substr(trim(str_replace("\r", '', (string) ($in['mensaje'] ?? ''))), 0, 1000);
        $datos['modalidad'] = (string) ($in['modalidad'] ?? '');
        $personas = trim((string) ($in['personas'] ?? ''));
        $datos['personas'] = $personas === '' ? null : (int) $personas;

        if (mb_strlen($datos['nombre']) < 2) {
            $errores['nombre'] = 'Indica tu nombre.';
        } elseif (preg_match('~://|www\.|@|\.(com|net|org|es|info|io|ru)\b~i', $datos['nombre'])) {
            // El nombre sale en el correo de confirmación: con un enlace serviría para mandar publicidad a otros.
            $errores['nombre'] = 'Escribe solo tu nombre, sin enlaces ni emails.';
        }
        if ($datos['telefono'] === null) {
            $errores['telefono'] = 'Escribe un teléfono válido (9 cifras).';
            $datos['telefono'] = trim((string) ($in['telefono'] ?? ''));
        }
        if (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) {
            $errores['email'] = $datos['email'] === '' ? 'Indica tu email: lo necesitamos para responderte.' : 'Revisa el email: parece que falta o sobra algo.';
        }
        // Sin saber qué quiere, la empresa no puede preparar el presupuesto. «aa aa aa» cuenta como una palabra.
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($datos['mensaje']), $palabras);
        if (count(array_unique($palabras[0])) < self::MIN_PALABRAS) {
            $errores['mensaje'] = $datos['mensaje'] === ''
                ? 'Cuéntanos qué necesitas: con una frase corta basta.'
                : 'Cuéntanos un poco más, al menos ' . self::MIN_PALABRAS . ' palabras.';
        } elseif (preg_match(self::ENLACE, $datos['mensaje'])) {
            // Casi todo el spam de formularios lleva enlaces, y a la empresa le llegarían en un correo nuestro.
            $errores['mensaje'] = 'Escríbelo sin enlaces, por favor.';
        }
        if (preg_match(self::ENLACE, $datos['municipio'])) {
            $datos['municipio'] = ''; // sale en el asunto de los correos
        }
        if ($datos['modalidad'] !== '' && !in_array($datos['modalidad'], $servicio['modalidades'] ?? [], true)) {
            $datos['modalidad'] = '';
        }
        if ($datos['personas'] !== null && ($datos['personas'] < 1 || $datos['personas'] > 50)) {
            $errores['personas'] = 'Indica un número de personas entre 1 y 50.';
        }
        if (empty($in['acepto'])) {
            $errores['acepto'] = 'Necesitamos tu consentimiento para tramitar la solicitud.';
        }
        return [$datos, $errores];
    }

    /**
     * Guarda el lead. $cobertura viene de Cobertura::resolver() en el momento del envío.
     * $meta: consentimiento_version, pagina_origen, referrer, utm (array), ip_hash, origen.
     */
    public function crear(array $datos, array $cobertura, array $meta): int
    {
        $ahora = Db::ahora();
        $modo = $cobertura['modo'];
        $duplicado = $this->buscarDuplicado($datos['telefono'], $datos['servicio']);
        $notas = trim(($duplicado ? 'Posible duplicado del lead #' . $duplicado . '. ' : '') . ($meta['nota'] ?? ''));

        $st = $this->db->prepare('INSERT INTO leads (creado, actualizado, origen, servicio, modalidad, tipo_cliente, cp, provincia,
                municipio, personas, mensaje, nombre, telefono, email, modo, profesional_id, estado, notas,
                consentimiento_version, pagina_origen, referrer, utm, ip_hash, espera_empresa, respaldo_id, avisado)
            VALUES (:creado, :actualizado, :origen, :servicio, :modalidad, :tipo_cliente, :cp, :provincia,
                :municipio, :personas, :mensaje, :nombre, :telefono, :email, :modo, :profesional_id, :estado, :notas,
                :consentimiento_version, :pagina_origen, :referrer, :utm, :ip_hash, :espera_empresa, :respaldo_id, :avisado)');
        $st->execute([
            'creado' => $ahora,
            'actualizado' => $ahora,
            'origen' => $meta['origen'] ?? 'web',
            'servicio' => $datos['servicio'],
            'modalidad' => $datos['modalidad'] ?? '',
            'tipo_cliente' => $datos['tipo_cliente'],
            'cp' => $datos['cp'],
            'provincia' => $datos['provincia'],
            'municipio' => $datos['municipio'] ?? '',
            'personas' => $datos['personas'] ?? null,
            'mensaje' => $datos['mensaje'] ?? '',
            'nombre' => $datos['nombre'],
            'telefono' => $datos['telefono'],
            'email' => $datos['email'] ?? '',
            'modo' => $modo,
            'profesional_id' => $cobertura['profesional']['id'] ?? null,
            'estado' => $modo === 'activo' ? 'nuevo' : 'espera',
            'notas' => $notas,
            'consentimiento_version' => $meta['consentimiento_version'] ?? '',
            'pagina_origen' => mb_substr((string) ($meta['pagina_origen'] ?? ''), 0, 300),
            'referrer' => mb_substr((string) ($meta['referrer'] ?? ''), 0, 300),
            'utm' => empty($meta['utm']) ? '' : json_encode($meta['utm'], JSON_UNESCAPED_UNICODE),
            'ip_hash' => $meta['ip_hash'] ?? '',
            'espera_empresa' => empty($cobertura['sin_confirmar']) ? '' : 'esperando',
            'respaldo_id' => $meta['respaldo_id'] ?? null,
            // Las que apunta el titular en el panel no necesitan aviso.
            'avisado' => ($meta['origen'] ?? 'web') === 'web' ? null : $ahora,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Guarda la solicitud del formulario, o devuelve null si es la misma que ya se guardó hace menos de una hora
     * (doble clic, página recargada): así la empresa no la recibe ni la paga dos veces.
     */
    public function crearUnaVez(array $datos, array $cobertura, array $meta): ?int
    {
        // Reserva la escritura antes de mirar: dos envíos a la vez no pueden pasar los dos.
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $id = $this->repetida($datos) ? null : $this->crear($datos, $cobertura, $meta);
            $this->db->exec('COMMIT');
            return $id;
        } catch (\Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    /** ¿Se ha guardado esta misma solicitud hace menos de una hora? */
    public function repetida(array $datos): bool
    {
        $st = $this->db->prepare('SELECT 1 FROM leads WHERE telefono = ? AND servicio = ? AND cp = ? AND email = ? AND mensaje = ? AND creado >= ? LIMIT 1');
        $st->execute([$datos['telefono'], $datos['servicio'], $datos['cp'], $datos['email'], $datos['mensaje'], gmdate('Y-m-d\TH:i:s\Z', time() - 3600)]);
        $si = $st->fetchColumn() !== false;
        $st->closeCursor();
        return $si;
    }

    /** Solicitudes del formulario recibidas desde ese momento. */
    public function recibidasDesde(int $desde): int
    {
        $st = $this->db->prepare("SELECT COUNT(*) FROM leads WHERE origen = 'web' AND creado >= ?");
        $st->execute([gmdate('Y-m-d\TH:i:s\Z', $desde)]);
        return (int) $st->fetchColumn();
    }

    public function marcarAvisado(int $id): void
    {
        $this->db->prepare('UPDATE leads SET avisado = ? WHERE id = ?')->execute([Db::ahora(), $id]);
    }

    /** Solicitudes recibidas entre esos dos momentos de las que no ha salido el aviso. @return list<int> */
    public function sinAvisar(int $desde, int $hasta): array
    {
        $st = $this->db->prepare('SELECT id FROM leads WHERE avisado IS NULL AND anonimizado IS NULL AND creado >= ? AND creado <= ? ORDER BY id LIMIT 20');
        $st->execute([gmdate('Y-m-d\TH:i:s\Z', $desde), gmdate('Y-m-d\TH:i:s\Z', $hasta)]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    public function obtener(int $id): ?array
    {
        $st = $this->db->prepare('SELECT l.*, p.nombre_comercial AS profesional_nombre, r.nombre_comercial AS respaldo_nombre FROM leads l
            LEFT JOIN profesionales p ON p.id = l.profesional_id LEFT JOIN profesionales r ON r.id = l.respaldo_id WHERE l.id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @return list<array> */
    public function listar(array $filtros, int $pagina = 1, int $porPagina = 50): array
    {
        [$where, $params] = $this->filtrosSql($filtros);
        $offset = max(0, ($pagina - 1) * $porPagina);
        $st = $this->db->prepare('SELECT l.*, p.nombre_comercial AS profesional_nombre FROM leads l
            LEFT JOIN profesionales p ON p.id = l.profesional_id' . $where . ' ORDER BY l.id DESC LIMIT ' . (int) $porPagina . ' OFFSET ' . (int) $offset);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function contar(array $filtros): int
    {
        [$where, $params] = $this->filtrosSql($filtros);
        $st = $this->db->prepare('SELECT COUNT(*) FROM leads l' . $where);
        $st->execute($params);
        return (int) $st->fetchColumn();
    }

    /** Recuento por estado del mes (AAAA-MM). @return array<string,int> */
    public function resumenMes(string $mes): array
    {
        $st = $this->db->prepare('SELECT estado, COUNT(*) AS n FROM leads WHERE creado >= ? AND creado < ? GROUP BY estado');
        $st->execute(self::rangoMes($mes));
        $resumen = array_fill_keys(array_keys(self::ESTADOS), 0);
        foreach ($st as $fila) {
            $resumen[$fila['estado']] = (int) $fila['n'];
        }
        return $resumen;
    }

    /** Leads en lista de espera de los últimos $dias días por provincia (señal de demanda). @return array<string,int> */
    public function demandaEnEspera(int $dias, int $ahora): array
    {
        $desde = gmdate('Y-m-d\TH:i:s\Z', $ahora - $dias * 86400);
        $st = $this->db->prepare("SELECT provincia, COUNT(*) AS n FROM leads WHERE modo = 'espera' AND creado >= ? GROUP BY provincia ORDER BY n DESC");
        $st->execute([$desde]);
        $res = [];
        foreach ($st as $fila) {
            $res[$fila['provincia']] = (int) $fila['n'];
        }
        return $res;
    }

    public function cambiarEstado(int $id, string $estado, string $motivo = ''): void
    {
        if (!isset(self::ESTADOS[$estado])) {
            throw new \InvalidArgumentException('Estado no válido');
        }
        if ($estado === 'invalido' && !isset(self::MOTIVOS_INVALIDO[$motivo])) {
            $motivo = 'otro';
        }
        $st = $this->db->prepare('UPDATE leads SET estado = ?, motivo_invalido = ?, actualizado = ? WHERE id = ?');
        $st->execute([$estado, $estado === 'invalido' ? $motivo : '', Db::ahora(), $id]);
        // Marcado a mano como enviado (por WhatsApp o por teléfono): también cuenta para la factura.
        if (in_array($estado, ['enviado', 'valido'], true)) {
            $this->db->prepare('UPDATE leads SET enviado = ?, precio = ' . self::PRECIO_EMPRESA . ' WHERE id = ? AND enviado IS NULL AND profesional_id IS NOT NULL')
                ->execute([Db::ahora(), $id]);
        }
    }

    public function marcarEnviado(int $id, int $profesionalId): void
    {
        $ahora = Db::ahora();
        // Volver a enviarlo a la misma empresa no lo cambia de mes ni de precio, ni quita que ya estuviera confirmado.
        $st = $this->db->prepare("UPDATE leads SET estado = CASE WHEN estado = 'valido' THEN estado ELSE 'enviado' END, motivo_invalido = '', actualizado = ?
            WHERE id = ? AND profesional_id = ? AND enviado IS NOT NULL");
        $st->execute([$ahora, $id, $profesionalId]);
        if ($st->rowCount() > 0) {
            return;
        }
        $this->db->prepare("UPDATE leads SET estado = 'enviado', motivo_invalido = '', profesional_id = ?, enviado = ?, actualizado = ? WHERE id = ?")
            ->execute([$profesionalId, $ahora, $ahora, $id]);
        $this->db->prepare('UPDATE leads SET precio = ' . self::PRECIO_EMPRESA . ' WHERE id = ?')->execute([$id]);
    }

    /** Solicitudes que esperan a que su empresa confirme el email. @return list<array> */
    public function esperandoEmpresa(?int $empresaId = null, string $desde = ''): array
    {
        $st = $this->db->prepare("SELECT * FROM leads WHERE espera_empresa <> '' AND enviado IS NULL AND anonimizado IS NULL AND estado <> 'invalido'
            AND (:empresa IS NULL OR profesional_id = :empresa) AND creado >= :desde ORDER BY id");
        $st->bindValue('empresa', $empresaId, $empresaId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $st->bindValue('desde', $desde);
        $st->execute();
        return $st->fetchAll();
    }

    /** Deja de esperar a la empresa ('') o anota que no confirmó a tiempo ('vencida'). */
    public function terminarEspera(int $id, string $valor = ''): void
    {
        $this->db->prepare('UPDATE leads SET espera_empresa = ?, actualizado = ? WHERE id = ?')->execute([$valor, Db::ahora(), $id]);
    }

    /** La empresa elegida no confirmó: la solicitud pasa a la otra que aceptó el cliente. */
    public function pasarARespaldo(int $id): void
    {
        $lead = $this->obtener($id);
        $nota = trim($lead['notas'] . ' La pidió a ' . $lead['profesional_nombre'] . ', que no confirmó su ficha a tiempo. El cliente aceptó que pasara a ' . $lead['respaldo_nombre'] . '.');
        $this->db->prepare("UPDATE leads SET profesional_id = respaldo_id, respaldo_id = NULL, espera_empresa = '', notas = ?, actualizado = ? WHERE id = ? AND respaldo_id IS NOT NULL")
            ->execute([$nota, Db::ahora(), $id]);
    }

    public function anotarAvisoEmpresa(int $id): void
    {
        $this->db->prepare('UPDATE leads SET empresa_avisada = ?, actualizado = ? WHERE id = ?')->execute([Db::ahora(), Db::ahora(), $id]);
    }

    public function guardarNotas(int $id, string $notas): void
    {
        $st = $this->db->prepare('UPDATE leads SET notas = ?, actualizado = ? WHERE id = ?');
        $st->execute([mb_substr($notas, 0, 4000), Db::ahora(), $id]);
    }

    /**
     * Anonimiza leads antiguos (RGPD): 24 meses en general y 12 meses los de lista de espera.
     * Conserva los datos no personales para estadísticas y facturación.
     */
    public function anonimizarAntiguos(int $ahora): int
    {
        $limiteGeneral = gmdate('Y-m-d\TH:i:s\Z', strtotime('-24 months', $ahora));
        $limiteEspera = gmdate('Y-m-d\TH:i:s\Z', strtotime('-12 months', $ahora));
        $st = $this->db->prepare("UPDATE leads SET nombre = '(anonimizado)', telefono = '', email = '', mensaje = '',
                municipio = '', notas = '', ip_hash = '', referrer = '', anonimizado = :ahora
            WHERE anonimizado IS NULL AND (creado < :general OR (modo = 'espera' AND estado = 'espera' AND creado < :espera))");
        $st->execute(['ahora' => Db::ahora(), 'general' => $limiteGeneral, 'espera' => $limiteEspera]);
        return $st->rowCount();
    }

    public function anonimizar(int $id): void
    {
        $st = $this->db->prepare("UPDATE leads SET nombre = '(anonimizado)', telefono = '', email = '', mensaje = '',
            municipio = '', notas = '', ip_hash = '', referrer = '', anonimizado = ? WHERE id = ?");
        $st->execute([Db::ahora(), $id]);
    }

    /** Principio y fin (sin incluir) de un mes AAAA-MM en hora española, en el formato UTC de la base de datos. @return array{0: string, 1: string} */
    public static function rangoMes(string $mes): array
    {
        $inicio = new \DateTimeImmutable($mes . '-01 00:00:00', new \DateTimeZone('Europe/Madrid'));
        $utc = fn (\DateTimeImmutable $d) => $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        return [$utc($inicio), $utc($inicio->modify('+1 month'))];
    }

    /**
     * Leads enviados cada mes (hora española), del más reciente al más antiguo.
     * @return array<string, array{enviados: int, invalidos: int, importe: float}>
     */
    public function mesesFacturacion(): array
    {
        $meses = [];
        $madrid = new \DateTimeZone('Europe/Madrid');
        foreach ($this->db->query("SELECT l.enviado, l.estado, COALESCE(l.precio, p.precio_lead, 0) AS precio FROM leads l
            LEFT JOIN profesionales p ON p.id = l.profesional_id
            WHERE l.estado IN ('enviado', 'valido', 'invalido') AND l.enviado IS NOT NULL ORDER BY l.enviado DESC") as $f) {
            $mes = (new \DateTimeImmutable($f['enviado']))->setTimezone($madrid)->format('Y-m');
            $meses[$mes] ??= ['enviados' => 0, 'invalidos' => 0, 'importe' => 0.0];
            $meses[$mes]['enviados']++;
            if ($f['estado'] === 'invalido') {
                $meses[$mes]['invalidos']++;
            } else {
                $meses[$mes]['importe'] += (float) $f['precio'];
            }
        }
        return $meses;
    }

    /** Da por buenos los leads de un mes y una empresa que siguen sin confirmar. */
    public function confirmarMes(string $mes, int $profesionalId): int
    {
        $st = $this->db->prepare("UPDATE leads SET estado = 'valido', actualizado = ? WHERE estado = 'enviado' AND profesional_id = ? AND enviado >= ? AND enviado < ?");
        $st->execute([Db::ahora(), $profesionalId, ...self::rangoMes($mes)]);
        return $st->rowCount();
    }

    /** Filas para la exportación mensual de facturación. @return list<array> */
    public function exportar(string $mes, ?int $profesionalId): array
    {
        [$desde, $hasta] = self::rangoMes($mes);
        $sql = "SELECT l.id, l.creado, l.enviado, l.servicio, l.modalidad, l.tipo_cliente, l.cp, l.provincia, l.municipio,
                l.nombre, l.telefono, l.estado, l.motivo_invalido, l.profesional_id,
                p.nombre_comercial AS profesional, COALESCE(l.precio, p.precio_lead, 0) AS precio_lead
            FROM leads l LEFT JOIN profesionales p ON p.id = l.profesional_id
            WHERE l.estado IN ('enviado', 'valido', 'invalido') AND l.enviado >= ? AND l.enviado < ?";
        $params = [$desde, $hasta];
        if ($profesionalId !== null) {
            $sql .= ' AND l.profesional_id = ?';
            $params[] = $profesionalId;
        }
        $st = $this->db->prepare($sql . ' ORDER BY l.enviado');
        $st->execute($params);
        return $st->fetchAll();
    }

    /** Normaliza teléfonos: españoles a 9 cifras; extranjeros con prefijo a +XXXXXXXX. */
    public static function normalizarTelefono(string $telefono): ?string
    {
        $limpio = preg_replace('/[\s.\-()\/]+/', '', $telefono);
        if (preg_match('/^(?:\+34|0034|34)?([6789]\d{8})$/', $limpio, $m)) {
            return $m[1];
        }
        if (preg_match('/^(?:\+|00)([1-9]\d{7,14})$/', $limpio, $m)) {
            return '+' . $m[1];
        }
        return null;
    }

    private function buscarDuplicado(string $telefono, string $servicio): ?int
    {
        $desde = gmdate('Y-m-d\TH:i:s\Z', time() - 30 * 86400);
        $st = $this->db->prepare('SELECT id FROM leads WHERE telefono = ? AND servicio = ? AND creado >= ? ORDER BY id DESC LIMIT 1');
        $st->execute([$telefono, $servicio, $desde]);
        $id = $st->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** @return array{0: string, 1: array} */
    private function filtrosSql(array $filtros): array
    {
        $cond = [];
        $params = [];
        foreach (['provincia', 'servicio', 'estado', 'modo'] as $campo) {
            if (!empty($filtros[$campo])) {
                $cond[] = "l.$campo = ?";
                $params[] = (string) $filtros[$campo];
            }
        }
        if (!empty($filtros['mes']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $filtros['mes'])) {
            $cond[] = 'l.creado >= ? AND l.creado < ?';
            array_push($params, ...self::rangoMes((string) $filtros['mes']));
        }
        if (!empty($filtros['q'])) {
            $cond[] = '(l.nombre LIKE ? OR l.telefono LIKE ? OR l.email LIKE ? OR l.cp LIKE ?)';
            $q = '%' . $filtros['q'] . '%';
            array_push($params, $q, $q, $q, $q);
        }
        return [$cond ? ' WHERE ' . implode(' AND ', $cond) : '', $params];
    }

    private static function linea(mixed $valor, int $max): string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', (string) $valor));
        return mb_substr($texto, 0, $max);
    }
}
