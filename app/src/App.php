<?php
declare(strict_types=1);

namespace AguaSinCal;

use PDO;
use RobThree\Auth\Providers\Qr\BaconQrCodeProvider;
use RobThree\Auth\TwoFactorAuth;
use Twig\Environment;

/**
 * Contenedor mínimo de la aplicación: rutas, configuración y servicios perezosos.
 *
 * - $raiz: carpeta del código (repo en local, ~/aguasincal-app en el servidor).
 * - $datos: carpeta de datos persistentes (~/aguasincal-data en el servidor, var/ en local).
 */
final class App
{
    private array $configs = [];
    private ?PDO $pdo = null;
    private ?Environment $twig = null;
    private ?Provincias $provincias = null;
    private ?Municipios $municipios = null;
    private ?string $claveCache = null;

    public function __construct(
        public readonly string $raiz,
        public readonly string $datos,
        private readonly array $local,
    ) {
    }

    /** Arranque estándar: detecta la carpeta de datos y carga config.local.php. */
    public static function desdeEntorno(?string $raiz = null): self
    {
        $raiz ??= dirname(__DIR__, 2);
        $datos = getenv('AGUASINCAL_DATA') ?: '';
        if ($datos === '') {
            $hermana = dirname($raiz) . '/aguasincal-data';
            $datos = is_dir($hermana) ? $hermana : $raiz . '/var';
        }
        $local = [];
        if (is_file($datos . '/config.local.php')) {
            $local = require $datos . '/config.local.php';
            // Vacío o a medio subir: mejor un error (la persona reintenta) que guardar una solicitud y no avisar a nadie.
            if (!is_array($local)) {
                throw new \RuntimeException('config.local.php está vacío o a medio subir');
            }
        }
        return new self($raiz, $datos, $local);
    }

    /**
     * Lee config/{nombre}.php del repositorio (cacheado).
     * En "site", el teléfono y el WhatsApp pueden venir de la configuración local (bloque "contacto"),
     * que el despliegue rellena con las variables TELEFONO y WHATSAPP de GitHub.
     */
    public function config(string $nombre): array
    {
        if (!isset($this->configs[$nombre])) {
            $config = require $this->raiz . '/config/' . $nombre . '.php';
            if ($nombre === 'site') {
                $config = self::aplicarContacto($config, (array) $this->local('contacto', []));
            }
            $this->configs[$nombre] = $config;
        }
        return $this->configs[$nombre];
    }

    /** Sustituye teléfono y WhatsApp de site.php si vienen en $contacto (vacío = sin cambios). */
    public static function aplicarContacto(array $site, array $contacto): array
    {
        $telefono = trim((string) ($contacto['telefono'] ?? ''));
        if ($telefono !== '' && ($enlace = self::numeroInternacional($telefono)) !== null) {
            $site['telefono_visible'] = $telefono;
            $site['telefono_enlace'] = $enlace;
        }
        $whatsapp = trim((string) ($contacto['whatsapp'] ?? ''));
        if ($whatsapp !== '' && ($numero = self::numeroInternacional($whatsapp)) !== null) {
            $site['whatsapp'] = $numero;
        }
        return $site;
    }

    /** "600 12 34 56" → "34600123456"; "+44 7911 123456" → "447911123456"; null si no es válido. */
    public static function numeroInternacional(string $numero): ?string
    {
        $limpio = preg_replace('/[\s.\-()\/]+/', '', $numero);
        if (preg_match('/^(?:\+34|0034|34)?([6789]\d{8})$/', $limpio, $m)) {
            return '34' . $m[1];
        }
        if (preg_match('/^(?:\+|00)([1-9]\d{7,14})$/', $limpio, $m)) {
            return $m[1];
        }
        return null;
    }

    /** Valor de config.local.php con notación "a.b". */
    public function local(string $clave, mixed $defecto = null): mixed
    {
        $valor = $this->local;
        foreach (explode('.', $clave) as $parte) {
            if (!is_array($valor) || !array_key_exists($parte, $valor)) {
                return $defecto;
            }
            $valor = $valor[$parte];
        }
        return $valor;
    }

    public function esProduccion(): bool
    {
        return $this->local('entorno', 'desarrollo') === 'produccion';
    }

    public function clave(): string
    {
        if ($this->claveCache !== null) {
            return $this->claveCache;
        }
        $clave = (string) $this->local('app_key', '');
        if ($clave === '') {
            $clave = $this->claveDeArchivo($this->esProduccion());
        }
        if (strlen($clave) < 32) {
            if ($this->esProduccion()) {
                throw new \RuntimeException('No se ha podido leer ni crear la clave de la aplicación en ' . $this->datos . '/app.key');
            }
            $clave = 'clave-de-desarrollo-no-usar-en-produccion';
        }
        return $this->claveCache = $clave;
    }

    /**
     * Clave guardada en datos/app.key. En producción se crea sola la primera vez (no sale nunca del servidor).
     * Se escribe en un temporal y se enlaza para que dos peticiones simultáneas no generen claves distintas.
     */
    private function claveDeArchivo(bool $crear): string
    {
        $archivo = $this->datos . '/app.key';
        if (!is_file($archivo) && $crear) {
            if (!is_dir($this->datos)) {
                mkdir($this->datos, 0700, true);
            }
            $temporal = $archivo . '.' . bin2hex(random_bytes(4));
            file_put_contents($temporal, base64_encode(random_bytes(48)));
            chmod($temporal, 0600);
            if (!@link($temporal, $archivo) && !is_file($archivo)) {
                rename($temporal, $archivo);
            }
            @unlink($temporal);
        }
        return is_file($archivo) ? trim((string) file_get_contents($archivo)) : '';
    }

    public function db(): PDO
    {
        if ($this->pdo === null) {
            $dsn = (string) $this->local('db.dsn', '');
            if ($dsn === '') {
                if (!is_dir($this->datos)) {
                    mkdir($this->datos, 0750, true);
                }
                $dsn = 'sqlite:' . $this->datos . '/aguasincal.sqlite';
            }
            $nueva = str_starts_with($dsn, 'sqlite:/') && !is_file(substr($dsn, 7));
            $this->pdo = Db::conectar($dsn);
            if ($nueva) {
                @chmod(substr($dsn, 7), 0600);
            }
            Db::migrar($this->pdo, $this->raiz . '/migrations');
            // Fichas del directorio añadidas por nosotros (solo hace algo cuando cambia data/empresas.csv).
            // Los tests lo desactivan con 'empresas_csv' => '' para no depender de las fichas reales.
            try {
                (new Directorio($this->pdo, $this->municipios(), $this->servicios()))
                    ->importar((string) $this->local('empresas_csv', $this->raiz . '/data/empresas.csv'));
            } catch (\Throwable $e) {
                error_log('[directorio] No se pudo importar data/empresas.csv: ' . $e->getMessage());
            }
        }
        return $this->pdo;
    }

    public function municipios(): Municipios
    {
        return $this->municipios ??= new Municipios($this->raiz . '/data/municipios.csv', $this->esProduccion() ? $this->datos . '/cache' : null);
    }

    public function directorio(): Directorio
    {
        return new Directorio($this->db(), $this->municipios(), $this->servicios());
    }

    public function provincias(): Provincias
    {
        return $this->provincias ??= new Provincias($this->config('provincias'));
    }

    public function servicios(): array
    {
        return $this->config('servicios');
    }

    public function twig(): Environment
    {
        return $this->twig ??= Vista::crear($this, $this->esProduccion() ? $this->datos . '/cache/twig' : null);
    }

    public function cobertura(): Cobertura
    {
        return new Cobertura($this->db(), $this->servicios());
    }

    public function esperas(): Esperas
    {
        return new Esperas($this);
    }

    public function leads(): Leads
    {
        return new Leads($this->db(), $this->provincias(), $this->servicios());
    }

    public function profesionales(): Profesionales
    {
        return new Profesionales($this->db());
    }

    public function limitador(): Limitador
    {
        return new Limitador($this->db());
    }

    public function firma(): Firma
    {
        return new Firma($this->clave());
    }

    public function tokenFormulario(): TokenFormulario
    {
        return new TokenFormulario($this->clave());
    }

    public function correo(): Correo
    {
        return new Correo((array) $this->local('correo', ['transporte' => 'archivo']), $this->datos . '/correo');
    }

    public function notificaciones(): Notificaciones
    {
        return new Notificaciones($this, $this->correo());
    }

    public function auth(): Auth
    {
        $tfa = new TwoFactorAuth(new BaconQrCodeProvider(borderWidth: 2, format: 'svg'), 'AguaSinCal');
        return new Auth($this->db(), $this->limitador(), $tfa);
    }

    /** URL absoluta del sitio (sin barra final). */
    public function url(string $ruta = ''): string
    {
        $base = rtrim((string) ($this->local('url') ?: $this->config('site')['url']), '/');
        return $base . $ruta;
    }

    public function rutaPanel(): string
    {
        return '/' . trim((string) $this->local('panel_ruta', 'gestion'), '/') . '/';
    }
}
