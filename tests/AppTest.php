<?php
declare(strict_types=1);

namespace AguaSinCal\Tests;

use AguaSinCal\App;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AppTest extends TestCase
{
    #[DataProvider('numeros')]
    public function testNumeroInternacional(string $entrada, ?string $esperado): void
    {
        $this->assertSame($esperado, App::numeroInternacional($entrada));
    }

    public static function numeros(): array
    {
        return [
            ['600 12 34 56', '34600123456'],
            ['+34 932-123-456', '34932123456'],
            ['0034611223344', '34611223344'],
            ['+44 7911 123456', '447911123456'],
            ['12', null],
            ['', null],
        ];
    }

    public function testElContactoLocalSustituyeAlDeSite(): void
    {
        $app = new App(dirname(__DIR__), sys_get_temp_dir(), ['contacto' => ['telefono' => '600 12 34 56', 'whatsapp' => '611 22 33 44']]);
        $site = $app->config('site');
        $this->assertSame('600 12 34 56', $site['telefono_visible']);
        $this->assertSame('34600123456', $site['telefono_enlace']);
        $this->assertSame('34611223344', $site['whatsapp']);
    }

    public function testSinContactoNoHayTelefono(): void
    {
        $site = (new App(dirname(__DIR__), sys_get_temp_dir(), ['contacto' => ['telefono' => '', 'whatsapp' => '']]))->config('site');
        $this->assertSame('', $site['telefono_enlace']);
        $this->assertSame('', $site['whatsapp']);
    }

    public function testLaClaveSeLeeDeAppKeyEnElServidor(): void
    {
        $datos = sys_get_temp_dir() . '/aguasincal-clave-' . bin2hex(random_bytes(4));
        mkdir($datos);
        file_put_contents($datos . '/app.key', str_repeat('z', 48) . "\n");
        $app = new App(dirname(__DIR__), $datos, ['entorno' => 'produccion']);
        $this->assertSame(str_repeat('z', 48), $app->clave());
    }


    public function testEnProduccionLaClaveSeCreaUnaSolaVez(): void
    {
        $datos = sys_get_temp_dir() . '/aguasincal-nueva-' . bin2hex(random_bytes(4));
        $clave = (new App(dirname(__DIR__), $datos, ['entorno' => 'produccion']))->clave();
        $this->assertGreaterThanOrEqual(32, strlen($clave));
        if (PHP_OS_FAMILY !== 'Windows') { // Windows no tiene permisos Unix; el servidor sí
            $this->assertSame('0600', substr(sprintf('%o', fileperms($datos . '/app.key')), -4));
        }
        $this->assertSame($clave, (new App(dirname(__DIR__), $datos, ['entorno' => 'produccion']))->clave(), 'Se reutiliza');
    }

    public function testEnDesarrolloNoSeCreaArchivoDeClave(): void
    {
        $datos = sys_get_temp_dir() . '/aguasincal-dev-' . bin2hex(random_bytes(4));
        (new App(dirname(__DIR__), $datos, ['entorno' => 'desarrollo']))->clave();
        $this->assertFileDoesNotExist($datos . '/app.key');
    }

    public function testUnaPlantillaCambiadaNoSeSirveDeLaCopiaAntigua(): void
    {
        $dir = sys_get_temp_dir() . '/aguasincal-twig-' . bin2hex(random_bytes(4));
        mkdir($dir . '/t', 0777, true);
        $ver = fn (): string => (new \Twig\Environment(\AguaSinCal\Vista::cargador($dir . '/t'), ['cache' => $dir . '/c']))->render('a.twig');
        file_put_contents($dir . '/t/b.twig', 'uno');
        file_put_contents($dir . '/t/a.twig', "{% include 'b.twig' %}");
        $fecha = time() - 3600;
        touch($dir . '/t/b.twig', $fecha);
        $this->assertSame('uno', $ver());
        file_put_contents($dir . '/t/b.twig', 'dos');
        touch($dir . '/t/b.twig', $fecha); // el FTP puede conservar una fecha anterior a la copia compilada
        $this->assertSame('dos', $ver());
    }
}
