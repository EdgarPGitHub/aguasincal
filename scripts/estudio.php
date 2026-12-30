<?php
declare(strict_types=1);

/**
 * Fija los datos de un estudio para la prensa: las cifras que cite un periódico no pueden cambiar cuando se actualice el SINAC.
 *
 *   php scripts/estudio.php 17,43 agua-dura-girona-tarragona
 *
 * Escribe data/estudios/<nombre>.json. La página es content/paginas/<nombre>.md, con «estudio: <nombre>» en la cabecera.
 */

use AguaSinCal\Build\DatosAgua;

require __DIR__ . '/../vendor/autoload.php';

[, $provincias, $nombre] = $argv + [1 => '', 2 => ''];
if (!preg_match('/^\d{2}(,\d{2})*$/', $provincias) || !preg_match('/^[a-z0-9-]+$/', $nombre)) {
    fwrite(STDERR, "Uso: php scripts/estudio.php 17,43 nombre-del-estudio\n");
    exit(1);
}
$raiz = dirname(__DIR__);
$filas = [];
$consultado = '';
foreach ((new DatosAgua($raiz . '/data'))->municipios() as $m) {
    if (!in_array($m['provincia'], explode(',', $provincias), true)) {
        continue;
    }
    $filas[] = array_intersect_key($m, array_flip(['ine', 'nombre', 'provincia', 'poblacion', 'lat', 'lon', 'dureza_fh', 'min_fh', 'max_fh', 'fecha']));
    $consultado = max($consultado, (string) ($m['agua']['consultado'] ?? ''));
}
is_dir($raiz . '/data/estudios') || mkdir($raiz . '/data/estudios');
file_put_contents("$raiz/data/estudios/$nombre.json", json_encode(
    ['consultado' => $consultado, 'provincias' => explode(',', $provincias), 'municipios' => $filas],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
) . "\n");
printf("%d municipios, %d con dureza, datos consultados hasta el %s\n", count($filas), count(array_filter($filas, fn ($m) => $m['dureza_fh'] !== null)), $consultado);
