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

    public function testLaFechaNoCambiaDeDiaConLaZonaHoraria(): void
    {
        $antes = date_default_timezone_get();
        try {
            foreach (['UTC', 'Europe/Madrid', 'America/New_York'] as $zona) {
                date_default_timezone_set($zona);
                $this->assertSame('16 de noviembre de 2026', \AguaSinCal\Vista::fecha('2026-11-16'), $zona);
                $this->assertSame('diciembre de 2026', \AguaSinCal\Vista::fecha('2026-12-01', true), $zona);
            }
        } finally {
            date_default_timezone_set($antes);
        }
    }

    public function testLaGuiaSeParteEnUnApartado(): void
    {
        $largo = str_repeat('a', 100);
        $html = "<h2>1</h2>$largo<h2>2</h2>$largo<h2>3</h2>$largo<h2>4</h2>$largo";
        [$antes, $despues] = \AguaSinCal\Vista::partirGuia($html);
        $this->assertSame($html, $antes . $despues);
        $this->assertStringStartsWith('<h2>3</h2>', $despues);
        $this->assertSame(['<h2>1</h2><p>x</p>', ''], \AguaSinCal\Vista::partirGuia('<h2>1</h2><p>x</p>'));
    }

    public function testCadaImagenLlevaSuVersion(): void
    {
        $raiz = dirname(__DIR__);
        $app = new App($raiz, sys_get_temp_dir(), []);
        $una = \AguaSinCal\Vista::versionImagen($app, 'img/inicio.jpg');
        $this->assertSame(substr((string) sha1_file("$raiz/assets/img/inicio.jpg"), 0, 10), $una);
        $this->assertNotSame($una, \AguaSinCal\Vista::versionImagen($app, '/img/empresas.jpg'));
        foreach (['css/estilos.css', 'img/no-existe.jpg', 'img/../css/estilos.css'] as $otra) {
            $this->assertNull(\AguaSinCal\Vista::versionImagen($app, $otra), $otra);
        }
        // Los estilos siguen con la versión común.
        $html = \AguaSinCal\Vista::crear($app, null, ['version_assets' => 'comun'])->createTemplate("{{ asset('css/estilos.css') }} {{ asset('img/inicio.jpg') }}")->render();
        $this->assertSame("/assets/css/estilos.css?v=comun /assets/img/inicio.jpg?v=$una", $html);
    }

    public function testCadaPaginaTieneSuIlustracion(): void
    {
        $de = fn (string $ruta, ?float $fh = null) => \AguaSinCal\Imagenes::dePagina($ruta, $fh)['nombre'];
        $this->assertSame('inicio', $de('/'));
        $this->assertSame('precio-descalcificador', $de('/guias/precio-descalcificador/'));
        $this->assertSame('descalcificadores', $de('/descalcificadores/barcelona/'));
        $this->assertSame('dureza-muy-dura', $de('/dureza-agua/barcelona/martorell/', 60.0));
        $this->assertSame('dureza-agua', $de('/dureza-agua/barcelona/'));
        $this->assertSame('empresas', $de('/empresa/mantenimiento-reparacion/'));
        $this->assertFalse(\AguaSinCal\Imagenes::dePagina('/guias/una-nueva/')['propia']);
        foreach (array_keys(\AguaSinCal\Imagenes::DIBUJOS) as $nombre) {
            foreach (['jpg' => [1200, 630], 'webp' => [900, 473]] as $ext => $medidas) {
                $this->assertSame($medidas, array_slice((array) getimagesize(dirname(__DIR__) . "/assets/img/$nombre.$ext"), 0, 2), "$nombre.$ext");
            }
        }
        // Toda guía y todo servicio publicado necesita su propio dibujo.
        foreach (glob(dirname(__DIR__) . '/content/{guias,servicios}/*.md', GLOB_BRACE) ?: [] as $archivo) {
            preg_match('/^ruta:\s*(\S+)/m', (string) file_get_contents($archivo), $r);
            $this->assertTrue(\AguaSinCal\Imagenes::dePagina($r[1])['propia'], basename($archivo));
        }
    }
}
