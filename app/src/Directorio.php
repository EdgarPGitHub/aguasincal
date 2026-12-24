<?php
declare(strict_types=1);

namespace AguaSinCal;

use PDO;

/**
 * Directorio público de empresas. Cada empresa es una fila de "profesionales" con ficha pública:
 * la misma ficha sirve para el directorio y para recibir leads.
 *
 * Orden en un municipio: primero las destacadas vigentes y luego el resto; dentro de cada grupo, de más cerca
 * a más lejos (la prioridad interna del panel, 0 por defecto, puede subir o bajar una ficha en su grupo).
 * Cada empresa aparece en los municipios dentro de su radio. En cada municipio se destacan como mucho MAX_DESTACADAS,
 * las más cercanas; las demás salen en la lista normal, por distancia, pero con su teléfono y su web. Una destacada puede ser «de respaldo» en
 * provincias enteras (columna provincias): sale en ellas y en su radio, destacada solo donde no llega otra.
 */
final class Directorio
{
    public const RADIOS = [10, 25, 50];
    /** Destacadas que se ven como tales en cada municipio. */
    public const MAX_DESTACADAS = 2;
    /** Empresas mínimas para que la página de un municipio sea indexable. */
    public const MIN_INDEXABLE = 3;
    /** Empresas mínimas para que un municipio tenga página propia de un servicio (config/listados.php). */
    public const MIN_SERVICIO = 5;
    /** Descripción mínima (caracteres) para indexar la ficha de una empresa. */
    public const MIN_DESCRIPCION_INDEXABLE = 120;
    public const ORIGENES = ['auto' => 'Añadida por AguaSinCal', 'empresa' => 'Alta de la empresa', 'propia' => 'Propia'];
    public const FICHAS = ['pendiente' => 'Pendiente de revisión', 'publicada' => 'Publicada', 'oculta' => 'Oculta'];

    public function __construct(private readonly PDO $db, private readonly Municipios $municipios, private readonly array $servicios)
    {
    }

    public function porId(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM profesionales WHERE id = ?');
        $st->execute([$id]);
        $fila = $st->fetch();
        return $fila ? $this->completar($fila) : null;
    }

    /** Ficha publicada por slug, también por uno antiguo (o null). Quien muestre la página debe redirigir si no es el actual. */
    public function publicada(string $slug): ?array
    {
        $st = $this->db->prepare("SELECT * FROM profesionales WHERE ficha = 'publicada' AND activo = 1
            AND (slug = :slug OR id = (SELECT profesional_id FROM direcciones_antiguas WHERE slug = :slug))");
        $st->execute(['slug' => $slug]);
        $fila = $st->fetch();
        return $fila ? $this->completar($fila) : null;
    }

    /** @return list<array> fichas con ese email */
    public function porEmail(string $email): array
    {
        $st = $this->db->prepare('SELECT * FROM profesionales WHERE lower(email) = lower(?) AND slug IS NOT NULL');
        $st->execute([trim($email)]);
        return array_map(fn ($f) => $this->completar($f), $st->fetchAll());
    }

    /** @return list<array> todas las fichas publicadas */
    public function publicadas(): array
    {
        $filas = $this->db->query("SELECT * FROM profesionales WHERE ficha = 'publicada' AND activo = 1 AND slug IS NOT NULL ORDER BY nombre_comercial")->fetchAll();
        return array_map(fn ($f) => $this->completar($f), $filas);
    }

    /**
     * Empresas que trabajan en el municipio $m, ordenadas para mostrar.
     * @return list<array> cada una con 'distancia' (km) y 'destacada' (bool)
     */
    public function para(array $m, string $hoy, ?string $servicio = null, ?array $publicadas = null): array
    {
        $lista = [];
        foreach ($publicadas ?? $this->publicadas() as $e) {
            if ($e['base'] === null || ($servicio !== null && !in_array($servicio, $e['servicios'], true))) {
                continue;
            }
            $distancia = $e['base']['ine'] === $m['ine'] ? 0.0 : Municipios::distanciaKm($m, $e['base']);
            $e['destacada'] = self::destacada($e, $hoy);
            // Muestra teléfono, web y reseñas aunque aquí no le toque uno de los puestos destacados.
            $e['contacto'] = $e['destacada'];
            // Una destacada con provincias de respaldo es siempre de respaldo, también dentro de su radio.
            $e['respaldo'] = $e['destacada'] && $e['provincias'] !== [];
            $enRadio = $distancia <= min((int) $e['radio_km'], max(self::RADIOS));
            if (!$enRadio && !($e['respaldo'] && in_array($m['provincia'], $e['provincias'], true))) {
                continue;
            }
            $e['distancia'] = round($distancia);
            $lista[] = $e;
        }
        $ordenar = function (array &$lista): void {
            usort($lista, fn ($a, $b) => [$a['destacada'] ? 0 : 1, -$a['prioridad'], $a['distancia'], $a['nombre_comercial']]
                <=> [$b['destacada'] ? 0 : 1, -$b['prioridad'], $b['distancia'], $b['nombre_comercial']]);
        };
        $ordenar($lista);
        // Se destacan las primeras de la zona; las de respaldo, solo si no hay ninguna. El resto, como una más de la lista.
        $deZona = array_filter($lista, fn ($e) => $e['destacada'] && !$e['respaldo']) !== [];
        $puestos = self::MAX_DESTACADAS;
        foreach ($lista as &$e) {
            $e['destacada'] = $e['destacada'] && !($deZona && $e['respaldo']) && $puestos-- > 0;
        }
        unset($e);
        $ordenar($lista);
        return $lista;
    }

    /** Empresas de la propia zona (sin las de respaldo): las que cuentan para indexar la página de un municipio. */
    public static function locales(array $lista): int
    {
        return count(array_filter($lista, fn ($e) => empty($e['respaldo'])));
    }

    /**
     * Reparte las empresas de un municipio para mostrarlas, cada una en un solo grupo y sin cambiar su orden:
     * las de descalcificadores, el resto de las de ósmosis y las demás.
     * @return array{descalcificadores: list<array>, 'osmosis-inversa': list<array>, otras: list<array>}
     */
    public static function agrupar(array $lista): array
    {
        $grupos = ['descalcificadores' => [], 'osmosis-inversa' => [], 'otras' => []];
        foreach ($lista as $e) {
            $grupo = array_values(array_intersect(['descalcificadores', 'osmosis-inversa'], $e['servicios']))[0] ?? 'otras';
            $grupos[$grupo][] = $e;
        }
        return $grupos;
    }

    /** Empresas de la lista que ofrecen ese servicio. @return list<array> */
    public static function conServicio(array $lista, string $servicio): array
    {
        return array_values(array_filter($lista, fn ($e) => in_array($servicio, $e['servicios'], true)));
    }

    /**
     * Destacada que corresponde al municipio escrito en una solicitud (o null): a qué web o empresa de la zona
     * le toca el lead.
     */
    public function destacadaDeZona(string $municipio, string $provincia, string $hoy, ?string $servicio = null): ?array
    {
        $m = $this->municipios->buscar($municipio, $provincia, 1)[0] ?? null;
        $primera = $m !== null ? ($this->para($m, $hoy, $servicio)[0] ?? null) : null;
        return $primera !== null && $primera['destacada'] ? $primera : null;
    }

    /**
     * Otra empresa para quien ha elegido una que no ha confirmado su email: la primera de su municipio (destacadas
     * delante y luego por cercanía) que ofrece el servicio y sí recibe las solicitudes. Null si no hay ninguna.
     */
    public function alternativa(array $empresa, string $provincia, string $servicio, string $hoy): ?array
    {
        if ($empresa['base'] === null || $empresa['base']['provincia'] !== $provincia) {
            return null;
        }
        foreach ($this->para($empresa['base'], $hoy, $servicio) as $e) {
            if ((int) $e['id'] !== (int) $empresa['id'] && $e['verificada'] && $e['email'] !== '') {
                return $e;
            }
        }
        return null;
    }

    /**
     * Municipios donde tienen su base las empresas publicadas, por provincia (para el índice del directorio).
     * @return array<string, list<array{m: array, n: int}>>
     */
    public function bases(): array
    {
        $cuenta = [];
        foreach ($this->publicadas() as $e) {
            if ($e['base'] !== null) {
                $cuenta[$e['base']['ine']] = ($cuenta[$e['base']['ine']] ?? 0) + 1;
            }
        }
        $porProvincia = [];
        foreach ($cuenta as $ine => $n) {
            $m = $this->municipios->obtener((string) $ine);
            $porProvincia[$m['provincia']][] = ['m' => $m, 'n' => $n];
        }
        foreach ($porProvincia as &$lista) {
            usort($lista, fn ($a, $b) => strcoll($a['m']['nombre'], $b['m']['nombre']));
        }
        ksort($porProvincia);
        return $porProvincia;
    }

    /** Fecha de hoy en España (AAAA-MM-DD), para saber qué destacadas siguen vigentes. */
    public static function hoy(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d');
    }

    public static function destacada(array $e, string $hoy): bool
    {
        return !empty($e['destacada_hasta']) && $e['destacada_hasta'] >= $hoy;
    }

    public static function indexable(array $e): bool
    {
        return $e['ficha'] === 'publicada' && mb_strlen(trim((string) $e['descripcion'])) >= self::MIN_DESCRIPCION_INDEXABLE;
    }

    /**
     * Valida los datos públicos de una ficha (alta, edición por la empresa y panel).
     * @return array{0: array, 1: array<string,string>, 2: list<array>} datos, errores y municipios sugeridos
     */
    public function validarFicha(array $in, bool $emailObligatorio): array
    {
        // Solo texto: un parámetro enviado como lista (campo[]=…) cuenta como vacío.
        $marcados = is_array($in['servicios'] ?? null) ? array_filter($in['servicios'], 'is_string') : [];
        $in = array_map(fn ($v) => is_array($v) ? '' : $v, $in);
        $servicios = array_values(array_intersect(array_keys($this->servicios), $marcados));
        $web = trim((string) ($in['web'] ?? ''));
        if ($web !== '' && !preg_match('#^https?://#i', $web)) {
            $web = 'https://' . $web;
        }
        $descripcion = trim((string) preg_replace('/[ \t]+/', ' ', strip_tags((string) ($in['descripcion'] ?? ''))));
        $datos = [
            'nombre_comercial' => self::linea((string) ($in['nombre_comercial'] ?? '')),
            'razon_social' => self::linea((string) ($in['razon_social'] ?? '')),
            'email' => trim((string) ($in['email'] ?? '')),
            'telefono' => preg_replace('/[^\d+]/', '', (string) ($in['telefono'] ?? '')),
            'web' => $web,
            'google_url' => trim((string) ($in['google_url'] ?? '')),
            'descripcion' => (string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $descripcion)),
            'servicios' => $servicios,
            'radio_km' => in_array((int) ($in['radio_km'] ?? 25), self::RADIOS, true) ? (int) ($in['radio_km'] ?? 25) : 25,
            'municipio_ine' => '',
            'municipio_texto' => trim((string) ($in['municipio'] ?? '')),
            'provincia' => sprintf('%02d', (int) ($in['provincia'] ?? 0)),
        ];
        $errores = [];
        $sugerencias = [];
        if ($datos['nombre_comercial'] === '' || mb_strlen($datos['nombre_comercial']) > 80) {
            $errores['nombre_comercial'] = 'Indica el nombre de la empresa (máximo 80 caracteres).';
        }
        if (mb_strlen($datos['razon_social']) > 120) {
            $errores['razon_social'] = 'La razón social es demasiado larga.';
        }
        foreach (['nombre_comercial', 'razon_social'] as $campo) {
            if (preg_match('#https?:|www\.|@#i', $datos[$campo])) {
                $errores[$campo] = 'Sin enlaces ni emails en el nombre.';
            }
        }
        if (($emailObligatorio || $datos['email'] !== '') && !filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) {
            $errores['email'] = 'Escribe un email válido: ahí te llegarán los clientes y el enlace para editar la ficha.';
        }
        if ($datos['telefono'] !== '' && !preg_match('/^\+?\d{9,15}$/', $datos['telefono'])) {
            $errores['telefono'] = 'El teléfono no parece válido.';
        }
        if ($web !== '' && (!filter_var($web, FILTER_VALIDATE_URL) || mb_strlen($web) > 200)) {
            $errores['web'] = 'La web no parece válida.';
        }
        if ($datos['google_url'] !== '' && !self::esPerfilGoogle($datos['google_url'])) {
            $errores['google_url'] = 'Pega el enlace de tu ficha de Google Maps: ábrela, pulsa «Compartir» y copia el enlace.';
        }
        if (mb_strlen($datos['descripcion']) > 1200) {
            $errores['descripcion'] = 'La descripción puede tener como máximo 1.200 caracteres.';
        } elseif (preg_match('#https?://|www\.#i', $datos['descripcion'])) {
            $errores['descripcion'] = 'No incluyas enlaces en la descripción: pon tu web en su campo.';
        }
        if (!$servicios) {
            $errores['servicios'] = 'Marca al menos un servicio.';
        }
        $m = null;
        if (preg_match('/^\d{5}$/', (string) ($in['municipio_ine'] ?? ''))) {
            $m = $this->municipios->obtener((string) $in['municipio_ine']);
        }
        if ($m === null && $datos['municipio_texto'] !== '') {
            $sugerencias = $this->municipios->buscar($datos['municipio_texto'], $datos['provincia'] !== '00' ? $datos['provincia'] : null, 6);
            $exacta = array_values(array_filter($sugerencias, fn ($s) => Municipios::normalizar($s['nombre']) === Municipios::normalizar($datos['municipio_texto'])
                || in_array(Municipios::normalizar($datos['municipio_texto']), array_map([Municipios::class, 'normalizar'], explode('/', $s['nombre'])), true)));
            $m = count($exacta) === 1 ? $exacta[0] : (count($sugerencias) === 1 ? $sugerencias[0] : null);
        }
        if ($m === null) {
            $errores['municipio'] = $sugerencias ? 'Elige tu municipio en la lista.' : 'No encontramos ese municipio. Revisa el nombre y la provincia.';
        } else {
            $datos['municipio_ine'] = $m['ine'];
            $datos['municipio_texto'] = $m['nombre'];
            $datos['provincia'] = $m['provincia'];
            $sugerencias = [];
        }
        return [$datos, $errores, $sugerencias];
    }

    /**
     * Otras fichas no ocultas con el mismo nombre, teléfono, web o email (posible duplicado al revisar un alta).
     * @return array<int, array{id: int, nombre_comercial: string, ficha: string, coincide: string[]}>
     */
    public function parecidas(array $e): array
    {
        $claves = fn (array $f) => array_filter([
            'nombre' => Municipios::normalizar((string) $f['nombre_comercial']),
            'teléfono' => substr((string) preg_replace('/\D/', '', (string) $f['telefono']), -9),
            'web' => Revision::dominioWeb((string) $f['web']),
            'email' => mb_strtolower(trim((string) $f['email'])),
        ]);
        $mias = $claves($e);
        $st = $this->db->prepare("SELECT id, nombre_comercial, telefono, web, email, ficha FROM profesionales WHERE id <> ? AND ficha <> 'oculta' ORDER BY nombre_comercial");
        $st->execute([(int) $e['id']]);
        $res = [];
        foreach ($st->fetchAll() as $f) {
            $coincide = array_keys(array_intersect_assoc($mias, $claves($f)));
            if ($coincide) {
                $res[] = ['id' => (int) $f['id'], 'nombre_comercial' => $f['nombre_comercial'], 'ficha' => $f['ficha'], 'coincide' => $coincide];
            }
        }
        return $res;
    }

    /** Publica un alta desde la revisión del panel, con lo que decide el titular en ese momento. */
    public function publicarRevisada(int $id, int $radio, bool $propia, ?string $destacadaHasta): void
    {
        $this->db->prepare("UPDATE profesionales SET ficha = 'publicada', radio_km = ?, origen = ?, destacada_hasta = ?, actualizado = ? WHERE id = ? AND ficha = 'pendiente'")
            ->execute([in_array($radio, self::RADIOS, true) ? $radio : 25, $propia ? 'propia' : 'empresa', $destacadaHasta, Db::ahora(), $id]);
    }

    /** Destaca una ficha hasta ese día (null = deja de estarlo) e indica si es una web nuestra. */
    public function destacarFicha(int $id, ?string $hasta, bool $propia): void
    {
        $origen = $propia ? "'propia'" : "CASE origen WHEN 'propia' THEN 'empresa' ELSE origen END";
        $this->db->prepare("UPDATE profesionales SET destacada_hasta = ?, origen = $origen, actualizado = ? WHERE id = ?")
            ->execute([$hasta, Db::ahora(), $id]);
    }

    /** La pendiente que lleva más tiempo esperando, o null. */
    public function siguientePendiente(): ?int
    {
        $id = $this->db->query("SELECT id FROM profesionales WHERE ficha = 'pendiente' ORDER BY creado, id LIMIT 1")->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** Cuántas altas esperan revisión (aviso del panel). */
    public function numPendientes(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM profesionales WHERE ficha = 'pendiente'")->fetchColumn();
    }

    /** Orden del panel: primero las pendientes; después las altas de empresas, de más nueva a más antigua; al final las añadidas por nosotros. */
    public static function ordenarParaPanel(array $lista): array
    {
        $grupo = fn (array $e) => $e['ficha'] === 'pendiente' ? 0 : ($e['origen'] === 'auto' ? 2 : 1);
        usort($lista, fn ($a, $b) => $grupo($a) <=> $grupo($b)
            ?: ($grupo($a) < 2 ? strcmp((string) $b['creado'], (string) $a['creado']) : 0)
            ?: strcasecmp($a['nombre_comercial'], $b['nombre_comercial']));
        return $lista;
    }

    /** Alta pública: queda pendiente de revisión. */
    public function alta(array $datos): int
    {
        $st = $this->db->prepare("INSERT INTO profesionales (nombre_comercial, razon_social, email, whatsapp, precio_lead, notas, activo, creado,
                slug, municipio_ine, servicios, descripcion, web, telefono, google_url, radio_km, origen, ficha, verificada, actualizado)
            VALUES (:nombre_comercial, :razon_social, :email, '', 0, '', 1, :ahora,
                :slug, :municipio_ine, :servicios, :descripcion, :web, :telefono, :google_url, :radio_km, 'empresa', 'pendiente', 0, :ahora)");
        $st->execute($this->columnas($datos) + ['email' => $datos['email'], 'slug' => $this->slugUnico($datos), 'ahora' => Db::ahora()]);
        return (int) $this->db->lastInsertId();
    }

    /** Edición de la ficha por la propia empresa (o desde el panel). */
    public function actualizarFicha(int $id, array $datos): void
    {
        $st = $this->db->prepare('UPDATE profesionales SET nombre_comercial = :nombre_comercial, razon_social = :razon_social,
            municipio_ine = :municipio_ine, servicios = :servicios, descripcion = :descripcion, web = :web, telefono = :telefono, google_url = :google_url,
            radio_km = :radio_km, actualizado = :ahora WHERE id = :id');
        $st->execute($this->columnas($datos) + ['ahora' => Db::ahora(), 'id' => $id]);
        $actual = $this->porId($id);
        if ($actual !== null && $actual['slug'] === null) {
            $this->db->prepare('UPDATE profesionales SET slug = ? WHERE id = ?')->execute([$this->slugUnico($datos, $id), $id]);
        }
    }

    /** Cambia la dirección de la ficha a la que le toca por su nombre y municipio actuales. La antigua seguirá llevando a ella. */
    public function actualizarDireccion(int $id): void
    {
        $e = $this->porId($id);
        if ($e === null || $e['slug'] === null || $e['base'] === null) {
            return;
        }
        $nueva = $this->slugUnico($e, $id);
        if ($nueva === $e['slug']) {
            return;
        }
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $this->db->prepare('DELETE FROM direcciones_antiguas WHERE slug = ?')->execute([$nueva]);
            $this->db->prepare('INSERT INTO direcciones_antiguas (slug, profesional_id) VALUES (?, ?)')->execute([$e['slug'], $id]);
            $this->db->prepare('UPDATE profesionales SET slug = ?, actualizado = ? WHERE id = ?')->execute([$nueva, Db::ahora(), $id]);
            $this->db->exec('COMMIT');
        } catch (\Throwable $ex) {
            $this->db->exec('ROLLBACK');
            throw $ex;
        }
    }

    /** Campos que solo cambia el titular desde el panel. */
    public function guardarAdmin(int $id, array $admin): void
    {
        $st = $this->db->prepare('UPDATE profesionales SET origen = :origen, ficha = :ficha, destacada_hasta = :destacada_hasta,
            prioridad = :prioridad, verificada = :verificada, provincias = :provincias, actualizado = :ahora WHERE id = :id');
        $st->execute($admin + ['provincias' => '', 'ahora' => Db::ahora(), 'id' => $id]);
        if ($admin['ficha'] !== 'oculta' && $this->porId($id)['slug'] === null) {
            throw new \RuntimeException('Una ficha publicada necesita municipio y servicios.');
        }
    }

    public function cambiarFicha(int $id, string $ficha): void
    {
        if (!isset(self::FICHAS[$ficha])) {
            throw new \InvalidArgumentException('Estado de ficha no válido');
        }
        $this->db->prepare('UPDATE profesionales SET ficha = ?, actualizado = ? WHERE id = ?')->execute([$ficha, Db::ahora(), $id]);
    }

    public function marcarVerificada(int $id): void
    {
        $this->db->prepare('UPDATE profesionales SET verificada = 1, actualizado = ? WHERE id = ?')->execute([Db::ahora(), $id]);
    }

    /** Nuevo email: hasta que lo confirme (guardando con su enlace), la ficha deja de estar verificada y no se le envía nada solo. */
    public function asignarEmail(int $id, string $email): void
    {
        $this->db->prepare("UPDATE profesionales SET email = ?, verificada = 0, emails_extra = '', envio_automatico = 0, actualizado = ? WHERE id = ?")->execute([$email, Db::ahora(), $id]);
    }

    /**
     * Dominio con el que la empresa puede reclamar su ficha sin esperar: el de su web ('' si no se puede).
     * Una ficha ya confirmada tiene dueño: cambiarla de email lo decide el titular.
     */
    public static function dominioReclamable(array $empresa): string
    {
        return $empresa['ficha'] === 'publicada' && !$empresa['verificada'] ? Revision::dominioPropio((string) $empresa['web']) : '';
    }

    /** ¿Demuestra este email que la ficha es suya? (es del dominio exacto de la web de la ficha) */
    public static function reclamable(array $empresa, string $email): bool
    {
        $dominio = self::dominioReclamable($empresa);
        return $dominio !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && mb_strtolower(substr((string) strrchr($email, '@'), 1)) === $dominio;
    }

    /** Huella del email para los enlaces de edición: si el email cambia, los enlaces anteriores dejan de valer. */
    public static function huellaEmail(string $email): string
    {
        return substr(hash('sha256', mb_strtolower(trim($email))), 0, 16);
    }

    /**
     * Importa data/empresas.csv (fichas añadidas por nosotros). Crea las que no existen (por slug) y corrige nombre,
     * municipio, servicios, web y teléfono de las que nadie ha tocado (ni la empresa ni el panel: «actualizado» sigue igual que «creado»):
     * nunca pisa lo que la empresa o el panel hayan cambiado. Se ejecuta solo cuando el archivo cambia.
     * Con «retirada» = 1, la ficha no se crea o, si nadie la ha tocado, se oculta (se puede recuperar desde el panel).
     * Columnas: slug;nombre;razon_social;municipio_ine;servicios;descripcion;web;telefono;email;radio_km;retirada (opcional)
     */
    public function importar(string $archivo): int
    {
        if (!is_file($archivo)) {
            return 0;
        }
        $huella = sha1_file($archivo);
        $st = $this->db->prepare("SELECT valor FROM ajustes WHERE clave = 'empresas_csv'");
        $st->execute();
        if ($st->fetchColumn() === $huella) {
            return 0;
        }
        $f = fopen($archivo, 'r');
        $cab = array_map(fn ($c) => trim((string) $c, "\xEF\xBB\xBF \t"), fgetcsv($f, 0, ';', '"', '') ?: []);
        $faltan = array_diff(['slug', 'nombre', 'municipio_ine', 'servicios'], $cab);
        if ($faltan) {
            fclose($f);
            throw new \RuntimeException('Faltan columnas en empresas.csv: ' . implode(', ', $faltan));
        }
        $nuevas = 0;
        $existe = $this->db->prepare('SELECT 1 FROM profesionales WHERE slug = :slug UNION SELECT 1 FROM direcciones_antiguas WHERE slug = :slug');
        $insertar = $this->db->prepare("INSERT INTO profesionales (nombre_comercial, razon_social, email, whatsapp, precio_lead, notas, activo, creado,
                slug, municipio_ine, servicios, descripcion, web, telefono, radio_km, origen, ficha, verificada, actualizado)
            VALUES (:nombre, :razon_social, :email, '', 0, '', 1, :ahora, :slug, :municipio_ine, :servicios, :descripcion, :web, :telefono,
                :radio_km, 'auto', 'publicada', 0, :ahora)");
        $corregir = $this->db->prepare("UPDATE profesionales SET nombre_comercial = :nombre, municipio_ine = :municipio_ine, servicios = :servicios, web = :web, telefono = :telefono
            WHERE slug = :slug AND origen = 'auto' AND verificada = 0 AND ficha = 'publicada' AND actualizado = creado");
        $retirar = $this->db->prepare("UPDATE profesionales SET ficha = 'oculta'
            WHERE slug = :slug AND origen = 'auto' AND verificada = 0 AND ficha = 'publicada' AND actualizado = creado");
        // Si algo falla, se deshace todo: nunca debe quedar una transacción abierta que se lleve por delante
        // lo que guarde después la misma petición (un lead, un alta).
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            while (($fila = fgetcsv($f, 0, ';', '"', '')) !== false) {
                if (count($fila) !== count($cab)) {
                    continue;
                }
                $e = array_combine($cab, array_map('trim', $fila));
                if (!preg_match('/^[a-z0-9-]{1,90}$/', $e['slug']) || $this->municipios->obtener($e['municipio_ine']) === null) {
                    continue;
                }
                if (($e['retirada'] ?? '') === '1') {
                    $retirar->execute(['slug' => $e['slug']]);
                    continue;
                }
                $datos = [
                    'nombre' => self::linea($e['nombre']), 'slug' => $e['slug'], 'municipio_ine' => $e['municipio_ine'],
                    'servicios' => json_encode(array_values(array_intersect(array_keys($this->servicios), explode(',', $e['servicios'])))),
                    'web' => preg_match('#^https?://[^\s"<>]+$#i', $e['web'] ?? '') ? $e['web'] : '',
                    'telefono' => (string) preg_replace('/[^\d+]/', '', $e['telefono'] ?? ''),
                ];
                $existe->execute(['slug' => $e['slug']]);
                $hay = (bool) $existe->fetchColumn();
                $existe->closeCursor();
                if ($hay) {
                    $corregir->execute($datos);
                    continue;
                }
                $insertar->execute($datos + [
                    'razon_social' => self::linea($e['razon_social'] ?? ''),
                    'email' => filter_var($e['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: '', 'ahora' => Db::ahora(),
                    'descripcion' => strip_tags($e['descripcion'] ?? ''),
                    'radio_km' => in_array((int) ($e['radio_km'] ?? 25), self::RADIOS, true) ? (int) $e['radio_km'] : 25,
                ]);
                $nuevas++;
            }
            $this->db->prepare("INSERT INTO ajustes (clave, valor) VALUES ('empresas_csv', ?) ON CONFLICT (clave) DO UPDATE SET valor = excluded.valor")
                ->execute([$huella]);
            $this->db->exec('COMMIT');
        } catch (\Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        } finally {
            fclose($f);
        }
        return $nuevas;
    }

    /** Enlace a una ficha de Google Maps (el que da «Compartir», el largo de Maps o el corto de reseñas). */
    public static function esPerfilGoogle(string $url): bool
    {
        return mb_strlen($url) <= 600 && filter_var($url, FILTER_VALIDATE_URL) !== false
            && preg_match('#^https://(maps\.app\.goo\.gl/\w|share\.google/\w|g\.page/\w|g\.co/kgs/\w|goo\.gl/maps/\w|maps\.google\.(com|es)/|(www\.)?google\.(com|es)/maps[/?]|search\.google\.com/local/)#i', $url) === 1;
    }

    /** Texto de una línea, sin etiquetas, saltos de línea ni caracteres de control. */
    private static function linea(string $texto): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags($texto)));
    }

    /** Añade a la fila los datos derivados: servicios como lista y municipio base. */
    public function completar(array $fila): array
    {
        $fila['servicios'] = json_decode((string) ($fila['servicios'] ?? '[]'), true) ?: [];
        $fila['base'] = ($fila['municipio_ine'] ?? '') !== '' ? $this->municipios->obtener((string) $fila['municipio_ine']) : null;
        $fila['prioridad'] = (int) ($fila['prioridad'] ?? 0);
        $fila['verificada'] = (int) ($fila['verificada'] ?? 0);
        $fila['provincias'] = array_values(array_filter(explode(',', (string) ($fila['provincias'] ?? ''))));
        return $fila;
    }

    private function columnas(array $datos): array
    {
        return [
            'nombre_comercial' => $datos['nombre_comercial'],
            'razon_social' => $datos['razon_social'],
            'municipio_ine' => $datos['municipio_ine'],
            'servicios' => json_encode(array_values($datos['servicios'])),
            'descripcion' => $datos['descripcion'],
            'web' => $datos['web'],
            'telefono' => $datos['telefono'],
            'google_url' => $datos['google_url'] ?? '',
            'radio_km' => $datos['radio_km'],
        ];
    }

    /** "Aguas Pepe" en Sabadell → aguas-pepe-sabadell (y -2, -3… si ya existe). */
    private function slugUnico(array $datos, ?int $excepto = null): string
    {
        $m = $this->municipios->obtener($datos['municipio_ine']);
        $nombre = Municipios::normalizar($datos['nombre_comercial']);
        $lugar = Municipios::normalizar(explode('/', (string) ($m['nombre'] ?? ''))[0]);
        $base = str_contains($nombre, $lugar) ? $nombre : trim($nombre . ' ' . $lugar);
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', $base), '-') ?: 'empresa';
        $base = substr($base, 0, 70);
        $st = $this->db->prepare('SELECT 1 FROM profesionales WHERE slug = :slug AND id IS NOT :id
            UNION SELECT 1 FROM direcciones_antiguas WHERE slug = :slug AND profesional_id IS NOT :id');
        for ($i = 1; ; $i++) {
            $slug = $i === 1 ? $base : $base . '-' . $i;
            $st->execute(['slug' => $slug, 'id' => $excepto]);
            if (!$st->fetchColumn()) {
                return $slug;
            }
        }
    }
}
