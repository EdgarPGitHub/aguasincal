<?php
declare(strict_types=1);

namespace AguaSinCal\Tests;

use AguaSinCal\Agua;
use AguaSinCal\Build\Mapa;
use PHPUnit\Framework\TestCase;

final class MapaTest extends TestCase
{
    private function municipio(string $nombre, ?float $lat, ?float $lon, ?float $fh, int $poblacion = 1000): array
    {
        return ['ine' => '08' . sprintf('%03d', crc32($nombre) % 1000), 'nombre' => $nombre, 'provincia' => '08', 'poblacion' => $poblacion,
            'lat' => $lat, 'lon' => $lon, 'dureza_fh' => $fh, 'ruta' => $fh === null ? null : '/dureza-agua/barcelona/x/'];
    }

    public function testColoresYTramosDeLaEscala(): void
    {
        $this->assertSame(array_column(Agua::ESCALA, 'clave'), array_keys(Mapa::COLORES));
        $this->assertSame(['blanda', 'Blanda (menos de 15)'], Mapa::tramos()[0]);
        $this->assertStringContainsString('más de 40', Mapa::tramos()[3][1]);
        // La leyenda de la web usa los mismos colores que el mapa.
        $css = (string) file_get_contents(dirname(__DIR__) . '/assets/css/estilos.css');
        foreach (Mapa::COLORES as $clave => $hex) {
            $this->assertStringContainsString(".punto-mapa--$clave { background: $hex; }", $css);
        }
    }

    public function testMapaDeProvincia(): void
    {
        $svg = Mapa::provincia([
            $this->municipio('Grande & Cía', 41.4, 2.1, 45.0, 90000),
            $this->municipio('Otro', 42.0, 1.8, 10.0),
            $this->municipio('Sin dato', 41.7, 2.0, null),
            $this->municipio('Sin coordenadas', null, null, 20.0),
        ]);
        $this->assertNotFalse(simplexml_load_string($svg));
        $this->assertStringContainsString('Grande &amp; Cía: 45,0 °fH (muy dura)', $svg);
        $this->assertSame(2, substr_count($svg, '<circle'));
        $this->assertStringNotContainsString('Sin coordenadas', $svg);
        // Un municipio sin coordenadas no estira el mapa: todo cabe en el lienzo.
        preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $v);
        preg_match_all('/<circle cx="([\d.]+)" cy="([\d.]+)"/', $svg, $c);
        $this->assertGreaterThan(200, max($c[2]) - min($c[2]));
        $this->assertLessThan((int) $v[2], max($c[2]));
        $this->assertSame('', Mapa::provincia([$this->municipio('Sin coordenadas', null, null, 20.0)]));
    }

    public function testMapaDeEspana(): void
    {
        $svg = Mapa::espana([$this->municipio('Uno', 41.4, 2.1, 45.0), $this->municipio('Dos', 40.0, -3.0, null)], 'Título', 'Fuente: SINAC');
        $this->assertNotFalse(simplexml_load_string($svg));
        $this->assertStringContainsString(Mapa::COLORES['muy-dura'] . '" d="M', $svg);
        $this->assertStringContainsString('Fuente: SINAC', $svg);
    }
}
