<?php
declare(strict_types=1);

namespace AguaSinCal\Tests;

use PHPUnit\Framework\TestCase;

final class CoberturaTest extends TestCase
{
    use Apoyo;

    public function testSinConfiguracionEsListaDeEspera(): void
    {
        $r = $this->app()->cobertura()->resolver('46', 'descalcificadores');
        $this->assertSame('espera', $r['modo']);
        $this->assertNull($r['profesional']);
    }

    public function testZonaActivaDevuelveElProfesional(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app);
        $app->cobertura()->guardar('08', 'descalcificadores', 'activo', $pro);
        $r = $app->cobertura()->resolver('08', 'descalcificadores');
        $this->assertSame('activo', $r['modo']);
        $this->assertSame('Aguas Prueba', $r['profesional']['nombre_comercial']);
        $this->assertSame('espera', $app->cobertura()->resolver('08', 'osmosis-inversa')['modo']);
    }

    public function testProfesionalInactivoSeTrataComoEspera(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app, ['activo' => 0]);
        $app->cobertura()->guardar('29', 'osmosis-inversa', 'activo', $pro);
        $this->assertSame('espera', $app->cobertura()->resolver('29', 'osmosis-inversa')['modo']);
    }

    public function testNoSePuedeActivarSinProfesional(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->app()->cobertura()->guardar('08', 'descalcificadores', 'activo', null);
    }

    public function testGuardarActualizaLaFila(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app);
        $app->cobertura()->guardar('08', 'descalcificadores', 'activo', $pro);
        $app->cobertura()->guardar('08', 'descalcificadores', 'espera', $pro);
        $this->assertSame('espera', $app->cobertura()->resolver('08', 'descalcificadores')['modo']);
        $this->assertCount(1, $app->cobertura()->mapa()['08']);
    }

    public function testActivaVariasProvinciasDeUnaVez(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app);
        $inactivo = $this->profesional($app, ['activo' => 0]);
        $app->cobertura()->guardar('08', 'comunidades', 'activo', $pro);
        $panel = new \AguaSinCal\Controladores\Panel($app);
        $enviar = function (array $post) use ($panel): string {
            [$p, $s, $g] = [$_POST, $_SERVER, $_GET];
            [$_POST, $_GET] = [$post + ['lote' => '1'], ['r' => 'cobertura']];
            $_SERVER['REQUEST_METHOD'] = 'POST';
            try {
                return (new \ReflectionMethod($panel, 'cobertura'))->invoke($panel);
            } finally {
                [$_POST, $_SERVER, $_GET] = [$p, $s, $g];
            }
        };
        $servicios = ['descalcificadores', 'osmosis-inversa'];
        foreach ([[], ['profesional' => (string) $pro, 'servicios' => $servicios], ['profesional' => (string) $inactivo, 'servicios' => $servicios, 'provincias' => ['17']],
            ['profesional' => (string) $pro, 'servicios' => ['nada', ['x']], 'provincias' => ['17']], ['profesional' => (string) $pro, 'servicios' => $servicios, 'provincias' => ['99']]] as $mal) {
            $this->assertStringContainsString('No se ha guardado nada', $enviar($mal));
        }
        $this->assertSame(['08'], array_map(fn ($c) => sprintf('%02d', $c), array_keys($app->cobertura()->mapa())));

        $html = $enviar(['profesional' => (string) $pro, 'servicios' => $servicios, 'provincias' => ['08', '17', '29']]);
        $this->assertStringContainsString('atiende ahora: Barcelona, Girona, Málaga.', $html);
        foreach (['08', '17', '29'] as $provincia) {
            $this->assertSame('activo', $app->cobertura()->resolver($provincia, 'osmosis-inversa')['modo']);
            $this->assertSame('espera', $app->cobertura()->resolver($provincia, 'filtros-agua')['modo']);
        }
        $this->assertSame('activo', $app->cobertura()->resolver('08', 'comunidades')['modo'], 'Lo que no se marca no cambia');
        $this->assertSame('espera', $app->cobertura()->resolver('25', 'descalcificadores')['modo']);
    }
}
