<?php
declare(strict_types=1);

namespace AguaSinCal\Build;

/**
 * IndexNow: avisa a Bing, Yandex y demás buscadores que lo usan de las páginas nuevas o cambiadas en cada despliegue.
 * (Google no usa IndexNow.) La clave está en config/site.php y se publica en /<clave>.txt.
 * Lo llama scripts/indexnow.php tras subir la web.
 */
final class IndexNow
{
    public const API = 'https://api.indexnow.org/indexnow';
    public const MAX_URLS = 10000; // límite del protocolo por petición

    /**
     * URLs públicas de los archivos cambiados, solo las que están en los sitemaps (así solo salen páginas indexables).
     * Los archivos vienen como en la lista del despliegue: «./guias/x/index.html».
     *
     * @param list<string> $archivos
     * @return list<string>
     */
    public static function urls(array $archivos, string $dist, string $base): array
    {
        $enSitemap = array_flip(self::urlsDeSitemaps($dist));
        $urls = [];
        foreach ($archivos as $archivo) {
            $ruta = ltrim(trim(str_replace('\\', '/', $archivo)), '.');
            if (!str_ends_with($ruta, '/index.html')) {
                continue;
            }
            $url = rtrim($base, '/') . substr($ruta, 0, -strlen('index.html'));
            if (isset($enSitemap[$url])) {
                $urls[$url] = true;
            }
        }
        return array_slice(array_keys($urls), 0, self::MAX_URLS);
    }

    /** @return list<string> */
    public static function urlsDeSitemaps(string $dist): array
    {
        $urls = [];
        foreach (glob($dist . '/sitemap-*.xml') ?: [] as $archivo) {
            preg_match_all('#<loc>([^<]+)</loc>#', (string) file_get_contents($archivo), $m);
            array_push($urls, ...array_map('html_entity_decode', $m[1]));
        }
        return $urls;
    }

    /** @param list<string> $urls */
    public static function cuerpo(array $urls, string $base, string $clave): string
    {
        return (string) json_encode([
            'host' => (string) parse_url($base, PHP_URL_HOST),
            'key' => $clave,
            'keyLocation' => rtrim($base, '/') . '/' . $clave . '.txt',
            'urlList' => $urls,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
