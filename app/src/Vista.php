<?php
declare(strict_types=1);

namespace AguaSinCal;

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Entorno Twig compartido por el generador estático y las páginas PHP
 * (formulario y panel), para que todo use el mismo diseño. Escapado HTML automático.
 */
final class Vista
{
    /**
     * Plantillas cuya copia compilada depende de su contenido. Twig solo la guarda por nombre, así que al desplegar una
     * plantilla cambiada el servidor seguía usando la antigua; por fecha tampoco es fiable, porque el FTP puede cambiarla.
     */
    public static function cargador(string $carpeta): FilesystemLoader
    {
        return new class($carpeta) extends FilesystemLoader {
            public function getCacheKey(string $name): string
            {
                return parent::getCacheKey($name) . '@' . sha1_file((string) $this->findTemplate($name));
            }
        };
    }

    public static function crear(App $app, ?string $cache = null, array $globales = []): Environment
    {
        $twig = new Environment(self::cargador($app->raiz . '/templates'), [
            'autoescape' => 'name', // HTML escapado; las plantillas .txt (emails) en texto plano
            'cache' => $cache ?? false,
            'strict_variables' => !$app->esProduccion(),
        ]);

        $site = $app->config('site');
        $version = $globales['version_assets'] ?? self::versionAssets($app);
        $twig->addGlobal('site', $site);
        $twig->addGlobal('servicios', $app->servicios());
        $twig->addGlobal('provincias', $app->config('provincias'));
        $twig->addGlobal('zonas_publicadas', $app->config('zonas-publicadas'));
        $twig->addGlobal('tipos_cliente', Leads::TIPOS_CLIENTE);
        $twig->addGlobal('modalidades', Leads::MODALIDADES);
        $twig->addGlobal('contacto_directo', $site['telefono_enlace'] !== '' || $site['whatsapp'] !== '');
        $twig->addGlobal('anio', (int) gmdate('Y'));
        foreach ($globales as $nombre => $valor) {
            $twig->addGlobal($nombre, $valor);
        }

        $twig->addFunction(new TwigFunction('asset', fn (string $ruta): string => '/assets/' . ltrim($ruta, '/') . '?v=' . (self::versionImagen($app, $ruta) ?? $version)));
        $twig->addFunction(new TwigFunction('url_abs', fn (string $ruta = '/'): string => rtrim($site['url'], '/') . $ruta));
        $twig->addFunction(new TwigFunction('imagen_pagina', [Imagenes::class, 'dePagina']));
        $twig->addFunction(new TwigFunction('dureza', [Agua::class, 'categoria']));
        $twig->addFunction(new TwigFunction('whatsapp_url', fn (string $texto = ''): string => $site['whatsapp'] === ''
            ? '' : 'https://wa.me/' . $site['whatsapp'] . ($texto !== '' ? '?text=' . rawurlencode($texto) : '')));
        $twig->addFilter(new TwigFilter('num', fn (float|int|string|null $n, int $dec = 0): string => $n === null || $n === ''
            ? '–' : number_format((float) $n, $dec, ',', '.')));
        $twig->addFilter(new TwigFilter('partir_guia', [self::class, 'partirGuia']));
        $twig->addFilter(new TwigFilter('fecha', [self::class, 'fecha']));
        $twig->addFilter(new TwigFilter('email_protegido', [self::class, 'emailProtegido'], ['is_safe' => ['html']]));
        return $twig;
    }

    /**
     * Parte el texto de una guía en dos por uno de sus apartados, hacia el primer tercio, para recordar ahí las
     * salidas (presupuesto y empresas). Con menos de 3 apartados no se parte.
     *
     * @return array{0: string, 1: string}
     */
    public static function partirGuia(string $html): array
    {
        preg_match_all('/<h2\b/', $html, $m, PREG_OFFSET_CAPTURE);
        $apartados = array_column($m[0], 1);
        if (count($apartados) < 3) {
            return [$html, ''];
        }
        foreach (array_slice($apartados, 2) as $corte) {
            if ($corte >= strlen($html) / 3) {
                break;
            }
        }
        return [substr($html, 0, $corte), substr($html, $corte)];
    }

    /** Fecha legible en español: "5 de octubre de 2026" (o "octubre de 2026" con $sinDia). */
    public static function fecha(?string $iso, bool $sinDia = false): string
    {
        if ($iso === null || $iso === '') {
            return '';
        }
        $t = strtotime($iso); // leer y escribir en la misma zona horaria: con UTC, «2026-11-16» salía como día 15
        if ($t === false) {
            return $iso;
        }
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $mes = $meses[(int) date('n', $t) - 1];
        return $sinDia ? $mes . ' de ' . date('Y', $t) : date('j', $t) . ' de ' . $mes . ' de ' . date('Y', $t);
    }

    /**
     * Email difícil de recolectar por robots de spam: en el HTML no aparece la dirección completa
     * ni un enlace mailto; assets/js/app.js lo convierte en un enlace normal para las personas.
     */
    public static function emailProtegido(string $email): string
    {
        $email = trim($email);
        $pos = strrpos($email, '@');
        if ($pos === false) {
            return htmlspecialchars($email, ENT_QUOTES);
        }
        $usuario = htmlspecialchars(substr($email, 0, $pos), ENT_QUOTES);
        $dominio = htmlspecialchars(substr($email, $pos + 1), ENT_QUOTES);
        return '<span class="email-protegido" data-u="' . strrev($usuario) . '" data-d="' . strrev($dominio) . '">'
            . $usuario . ' [arroba] ' . $dominio . '</span>';
    }

    /**
     * Cada imagen lleva su propia versión: con una común, añadir una cambiaba todas las páginas y había que volver a
     * subir la web entera. Da null si no es una imagen de assets/img o no se encuentra.
     */
    public static function versionImagen(App $app, string $ruta): ?string
    {
        static $versiones = [];
        $ruta = ltrim($ruta, '/');
        if (!preg_match('#^img/[a-z0-9-]+\.(jpg|webp)$#D', $ruta)) {
            return null;
        }
        foreach ([defined('AGUASINCAL_PUBLICA') ? (string) constant('AGUASINCAL_PUBLICA') : '', $app->raiz] as $dir) {
            $archivo = $dir . '/assets/' . $ruta;
            if ($dir !== '' && (isset($versiones[$archivo]) || is_file($archivo))) {
                return $versiones[$archivo] ??= substr((string) sha1_file($archivo), 0, 10);
            }
        }
        return null;
    }

    /** Versión de los estilos y el JavaScript: la escribe el generador en _build.json junto a la web publicada. */
    private static function versionAssets(App $app): string
    {
        $publica = defined('AGUASINCAL_PUBLICA') ? (string) constant('AGUASINCAL_PUBLICA') : '';
        foreach ([$publica, $app->raiz . '/dist'] as $dir) {
            if ($dir !== '' && is_file($dir . '/_build.json')) {
                $info = json_decode((string) file_get_contents($dir . '/_build.json'), true);
                return (string) ($info['version'] ?? '1');
            }
        }
        return '1';
    }
}
