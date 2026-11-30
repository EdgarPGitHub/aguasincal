<?php
declare(strict_types=1);

/**
 * Avisa por IndexNow (Bing, Yandex…) de las páginas que ha cambiado un despliegue. Lo usa .github/workflows/deploy.yml.
 *
 *   php scripts/indexnow.php <dist> <lista-de-archivos-cambiados>
 *
 * Solo avisa de páginas que están en los sitemaps. Si falla, avisa pero no para el despliegue.
 */

require dirname(__DIR__) . '/build/src/IndexNow.php';

use AguaSinCal\Build\IndexNow;

[, $dist, $lista] = $argv + [null, null, null];
if (!$dist || !$lista || !is_dir($dist)) {
    fwrite(STDERR, "Uso: php scripts/indexnow.php <dist> <lista-de-archivos-cambiados>\n");
    exit(1);
}
$site = require dirname(__DIR__) . '/config/site.php';
$clave = (string) ($site['indexnow_clave'] ?? '');
$base = (string) $site['url'];
if (!preg_match('/^[a-f0-9]{32}$/', $clave)) {
    echo "IndexNow: sin clave en config/site.php, no se avisa.\n";
    exit(0);
}
$archivos = is_file($lista) ? (file($lista, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
$urls = IndexNow::urls($archivos, $dist, $base);
if (!$urls) {
    echo "IndexNow: ninguna página indexable ha cambiado.\n";
    exit(0);
}

$contexto = stream_context_create(['http' => [
    'method' => 'POST',
    'header' => "Content-Type: application/json; charset=utf-8\r\n",
    'content' => IndexNow::cuerpo($urls, $base, $clave),
    'timeout' => 30,
    'ignore_errors' => true,
]]);
$respuesta = @file_get_contents(IndexNow::API, false, $contexto);
$estado = isset($http_response_header[0]) && preg_match('#\s(\d{3})\s?#', $http_response_header[0], $m) ? (int) $m[1] : 0;
// 200 = recibido; 202 = recibido, la clave se validará después. 403/422 = clave o URLs no válidas; 429 = demasiadas.
if ($estado === 200 || $estado === 202) {
    echo 'IndexNow: avisadas ' . count($urls) . " páginas (respuesta $estado).\n";
    foreach (array_slice($urls, 0, 10) as $u) {
        echo "  $u\n";
    }
    if (count($urls) > 10) {
        echo '  … y ' . (count($urls) - 10) . " más\n";
    }
} else {
    echo "::warning::IndexNow no aceptó el aviso (respuesta $estado): " . substr((string) $respuesta, 0, 300) . "\n";
}
