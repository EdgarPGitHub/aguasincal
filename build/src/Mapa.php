<?php
declare(strict_types=1);

namespace AguaSinCal\Build;

use AguaSinCal\Agua;

/**
 * Mapas de dureza en SVG, solo con las coordenadas de los municipios: los que no tienen datos, en gris, dibujan el
 * territorio, y los que tienen, con su color encima. No hacen falta límites provinciales ni servicios externos.
 *
 * Los colores son una sola gama de claro a oscuro (se distingue sin ver bien los colores y al imprimir en gris).
 */
final class Mapa
{
    public const COLORES = ['blanda' => '#5db3e6', 'media' => '#1f86c4', 'dura' => '#0b5a94', 'muy-dura' => '#0b2947'];
    private const BASE = '#d3dbe4';
    private const TINTA = '#0f1f33';
    private const FUENTE = 'system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif';
    /** Ciudades con nombre en el mapa de España: INE => lado de la etiqueta */
    private const CIUDADES = [
        '28079' => 'd', '08019' => 'd', '46250' => 'd', '41091' => 'i', '50297' => 'd', '29067' => 'd', '30030' => 'd', '07040' => 'd',
        '48020' => 'd', '15030' => 'd', '47186' => 'i', '14021' => 'd', '03014' => 'd', '35016' => 'd', '38038' => 'd', '33044' => 'd',
    ];

    /**
     * Mapa de España: península, Baleares, Ceuta y Melilla, con Canarias en un recuadro.
     * @param list<array> $municipios todos, con lat, lon, provincia y dureza_fh (null sin datos)
     */
    public static function espana(array $municipios, string $titulo, string $pie): string
    {
        $municipios = self::situables($municipios);
        $escala = 96.0;
        $cos = cos(deg2rad(40));
        $peninsula = fn (array $m) => [($m['lon'] + 9.45) * $cos * $escala + 10, (43.95 - $m['lat']) * $escala + 10];
        $cosCan = cos(deg2rad(28.5));
        $canarias = fn (array $m) => [($m['lon'] + 18.25) * $cosCan * 66 + 24, (29.35 - $m['lat']) * 66 + 800];
        $punto = fn (array $m) => in_array($m['provincia'], ['35', '38'], true) ? $canarias($m) : $peninsula($m);

        $base = '';
        $tandas = [];
        $ciudades = '';
        foreach ($municipios as $m) {
            [$x, $y] = $punto($m);
            $d = self::punto($x, $y);
            $base .= $d;
            if ($m['dureza_fh'] !== null) {
                // En tandas mezcladas: si se pintara una categoría entera después de otra, la última taparía a las demás.
                $tandas[crc32($m['ine']) % 12][Agua::categoria($m['dureza_fh'])['clave']][] = $d;
            }
            if (isset(self::CIUDADES[$m['ine']])) {
                $derecha = self::CIUDADES[$m['ine']] === 'd';
                $ciudades .= self::etiqueta($x + ($derecha ? 9 : -9), $y + 6, self::nombre($m['nombre']), $derecha ? 'start' : 'end', 19);
            }
        }
        ksort($tandas);
        $color = '';
        foreach ($tandas as $porClase) {
            foreach (self::COLORES as $clave => $hex) {
                $color .= isset($porClase[$clave]) ? '<path stroke="' . $hex . '" d="' . implode('', $porClase[$clave]) . '"/>' : '';
            }
        }
        $leyenda = '';
        $y = 832;
        foreach (self::tramos() as [$clave, $texto]) {
            $leyenda .= sprintf('<circle cx="560" cy="%d" r="9" fill="%s"/><text x="580" y="%d">%s</text>', $y - 6, self::COLORES[$clave], $y, $texto);
            $y += 29;
        }
        $leyenda .= sprintf('<circle cx="560" cy="%d" r="6" fill="%s"/><text x="580" y="%d">Sin datos recientes</text>', $y - 6, self::BASE, $y);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1040 1000" role="img" aria-labelledby="mapa-t"><title id="mapa-t">' . self::x($titulo) . '</title>'
            . '<rect width="1040" height="1000" fill="#fff"/>'
            . '<g fill="none" stroke-linecap="round"><path stroke="' . self::BASE . '" stroke-width="4.5" d="' . $base . '"/><g stroke-width="8.5">' . $color . '</g></g>'
            . '<path d="M10 790H322V940H10Z" fill="none" stroke="#b9c4d0"/>'
            . '<g font-family="' . self::FUENTE . '" fill="' . self::TINTA . '">' . $ciudades
            . '<g font-size="19"><text x="551" y="796" font-weight="700">Dureza del agua (°fH)</text>' . $leyenda . '</g>'
            . '<text x="10" y="986" font-size="16" fill="#46566c">' . self::x($pie) . '</text></g></svg>';
    }

    /**
     * Mapa de una provincia: cada municipio con datos dice su dureza al pasar por encima y lleva a su ficha.
     * @param list<array> $municipios todos los de la provincia, con lat, lon, poblacion, dureza_fh y ruta (o null)
     */
    public static function provincia(array $municipios): string
    {
        $municipios = self::situables($municipios);
        if (!$municipios) {
            return '';
        }
        $lats = array_column($municipios, 'lat');
        $lons = array_column($municipios, 'lon');
        $cos = cos(deg2rad((max($lats) + min($lats)) / 2));
        $ancho = max(0.05, (max($lons) - min($lons)) * $cos);
        $alto = max(0.05, max($lats) - min($lats));
        $escala = min(600 / $ancho, 520 / $alto);
        $margen = 40;
        $w = 720;
        $h = (int) round($alto * $escala + 2 * $margen);
        $x0 = ($w - $ancho * $escala) / 2;
        $punto = fn (array $m) => [($m['lon'] - min($lons)) * $cos * $escala + $x0, (max($lats) - $m['lat']) * $escala + $margen];

        $base = '';
        $puntos = '';
        $etiquetas = '';
        usort($municipios, fn ($a, $b) => $b['poblacion'] <=> $a['poblacion']);
        $ocupado = [];
        foreach ($municipios as $m) {
            [$x, $y] = $punto($m);
            if ($m['dureza_fh'] === null) {
                $base .= self::punto($x, $y);
                continue;
            }
            $cat = Agua::categoria($m['dureza_fh']);
            $circulo = sprintf('<circle cx="%s" cy="%s" r="8" fill="%s"><title>%s: %s °fH (%s)</title></circle>', self::n($x), self::n($y), self::COLORES[$cat['clave']],
                self::x($m['nombre']), number_format($m['dureza_fh'], 1, ',', '.'), mb_strtolower($cat['nombre']));
            // La tabla de debajo tiene los mismos enlaces: aquí no se repiten para el teclado ni los lectores de pantalla.
            $puntos .= !empty($m['ruta']) ? '<a href="' . self::x($m['ruta']) . '" tabindex="-1">' . $circulo . '</a>' : $circulo;
            // Nombre de los más poblados, si no pisa a otro.
            if (count($ocupado) < 7) {
                $texto = self::nombre($m['nombre']);
                $largo = mb_strlen($texto) * 9.2;
                $derecha = $x + 12 + $largo < $w;
                $caja = [$derecha ? $x + 12 : $x - 12 - $largo, $y - 12, $derecha ? $x + 12 + $largo : $x - 12, $y + 12];
                $choca = array_filter($ocupado, fn ($o) => $caja[0] < $o[2] && $caja[2] > $o[0] && $caja[1] < $o[3] && $caja[3] > $o[1]);
                if (!$choca && $caja[0] > 0) {
                    $ocupado[] = $caja;
                    $etiquetas .= self::etiqueta($derecha ? $caja[0] : $caja[2], $y + 6, $texto, $derecha ? 'start' : 'end', 17);
                }
            }
        }
        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" aria-hidden="true">', $w, $h)
            . '<path fill="none" stroke="' . self::BASE . '" stroke-width="7" stroke-linecap="round" d="' . $base . '"/>'
            . '<g stroke="#fff" stroke-width="1.5">' . $puntos . '</g>'
            . '<g font-family="' . self::FUENTE . '" fill="' . self::TINTA . '" pointer-events="none">' . $etiquetas . '</g></svg>';
    }

    /** @return list<array{0: string, 1: string}> clave y texto de cada tramo, con sus límites */
    public static function tramos(): array
    {
        $desde = 0;
        $tramos = [];
        foreach (Agua::ESCALA as $t) {
            $rango = $t['hasta'] === null ? "más de $desde" : ($desde === 0 ? 'menos de ' . $t['hasta'] : "$desde a {$t['hasta']}");
            $tramos[] = [$t['clave'], $t['nombre'] . ' (' . $rango . ')'];
            $desde = $t['hasta'];
        }
        return $tramos;
    }

    /** Unos pocos municipios muy pequeños no tienen coordenadas en data/municipios.csv: salen en las tablas, no en el mapa. */
    private static function situables(array $municipios): array
    {
        return array_values(array_filter($municipios, fn ($m) => $m['lat'] !== null && $m['lon'] !== null));
    }

    private static function punto(float $x, float $y): string
    {
        return 'M' . self::n($x) . ' ' . self::n($y) . 'h0';
    }

    private static function etiqueta(float $x, float $y, string $texto, string $ancla, int $cuerpo): string
    {
        return sprintf('<text x="%s" y="%s" text-anchor="%s" font-size="%d" font-weight="600" stroke="#fff" stroke-width="4" stroke-linejoin="round" paint-order="stroke">%s</text>',
            self::n($x), self::n($y), $ancla, $cuerpo, self::x($texto));
    }

    /** En los nombres dobles (Alacant/Alicante), el segundo. */
    private static function nombre(string $nombre): string
    {
        $corto = ['Santa Cruz de Tenerife' => 'Santa Cruz', 'Palmas de Gran Canaria, Las' => 'Las Palmas', 'Las Palmas de Gran Canaria' => 'Las Palmas'];
        if (isset($corto[$nombre])) {
            return $corto[$nombre];
        }
        $partes = explode('/', $nombre);
        return trim(end($partes));
    }

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
    }

    private static function x(string $t): string
    {
        return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES);
    }
}
