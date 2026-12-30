<?php
declare(strict_types=1);

namespace AguaSinCal\Tests;

use AguaSinCal\App;
use AguaSinCal\Build\Generador;
use PHPUnit\Framework\TestCase;

/** Genera la web con los datos ficticios de tests/fixtures y comprueba el resultado. */
final class GeneradorTest extends TestCase
{
    private static string $salida;
    private static \AguaSinCal\Build\Informe $informe;

    public static function setUpBeforeClass(): void
    {
        $raiz = dirname(__DIR__);
        self::$salida = sys_get_temp_dir() . '/aguasincal-dist-' . bin2hex(random_bytes(4));
        $app = new App($raiz, sys_get_temp_dir(), ['entorno' => 'build']);
        self::$informe = (new Generador($app, [
            'salida' => self::$salida, 'app' => '../aguasincal-app', 'panel' => 'gestion-prueba',
            'noindex' => false, 'hoy' => '2026-10-05', 'datos' => $raiz . '/tests/fixtures/data',
        ]))->generar();
    }

    public function testSinErrores(): void
    {
        $this->assertSame([], self::$informe->errores);
    }

    public function testSoloMunicipiosGrandesYConMuestraRecienteTienenPagina(): void
    {
        $this->assertFileExists(self::$salida . '/dureza-agua/barcelona/vilaprova-de-mar/index.html');
        $this->assertFileExists(self::$salida . '/dureza-agua/barcelona/barcelona/index.html');
        $this->assertFileDoesNotExist(self::$salida . '/dureza-agua/barcelona/poblet-de-test/index.html', 'Menos de 1.000 habitantes');
        $this->assertFileDoesNotExist(self::$salida . '/dureza-agua/barcelona/riera-ficticia/index.html', 'Muestra de hace más de 24 meses');
        $provincia = (string) file_get_contents(self::$salida . '/dureza-agua/barcelona/index.html');
        $this->assertStringContainsString('Poblet de Test', $provincia, 'Aparece en la tabla de la provincia');
    }

    /** Las cifras que cita la prensa no pueden cambiar aunque se actualicen los datos del SINAC. */
    public function testElEstudioUsaSusDatosFijados(): void
    {
        $html = (string) file_get_contents(self::$salida . '/estudios/agua-dura-girona-tarragona/index.html');
        $this->assertMatchesRegularExpression('~21 %</span><span class="dato__nombre">de los habitantes de Girona~', $html);
        $this->assertMatchesRegularExpression('~88 %</span><span class="dato__nombre">de los habitantes de Tarragona~', $html);
        $csv = (string) file_get_contents(self::$salida . '/datos/estudio-agua-dura-girona-tarragona.csv');
        $this->assertStringContainsString('17137,Porqueres,Girona,4811,82.7', $csv);
        $this->assertStringNotContainsString('Banyoles', $csv, 'Análisis de hace más de 24 meses');
    }

    public function testPaginasNoIndexablesNoEstanEnElSitemap(): void
    {
        // Provincia de una zona de trabajo sin municipios con datos: existe (se enlaza) pero no se indexa.
        $girona = (string) file_get_contents(self::$salida . '/dureza-agua/girona/index.html');
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow">', $girona);
        $sitemaps = implode('', array_map('file_get_contents', glob(self::$salida . '/sitemap-*.xml')));
        $this->assertStringNotContainsString('/dureza-agua/girona/', $sitemaps);
        $this->assertStringContainsString('/dureza-agua/barcelona/vilaprova-de-mar/', $sitemaps);
        $this->assertStringContainsString('/guias/descalcificador-no-gasta-sal/', $sitemaps, 'Guías publicadas con firma de la marca');
        $guia = (string) file_get_contents(self::$salida . '/guias/descalcificador-no-gasta-sal/index.html');
        $this->assertStringContainsString('Equipo AguaSinCal', $guia);
    }

    public function testElBuscadorDeEmpresasEstaEnTodasLasPaginas(): void
    {
        $portada = (string) file_get_contents(self::$salida . '/index.html');
        $this->assertStringContainsString('id="portada-poblacion" name="q"', $portada);
        $this->assertStringNotContainsString('class="boton flotante"', $portada, 'En la portada ya está el buscador');
        $municipio = (string) file_get_contents(self::$salida . '/dureza-agua/barcelona/vilaprova-de-mar/index.html');
        $this->assertStringContainsString('class="boton flotante" href="/empresas/"', $municipio, 'Sin JavaScript lleva al directorio');
        $this->assertStringContainsString('id="ventana-poblacion" name="q" type="search" placeholder="P. ej. Sabadell" value="Vilaprova de Mar"', $municipio);
        $this->assertStringNotContainsString('¿Quién lo instala en', $municipio, 'Sin empresas cerca no se promete una lista');
    }

    public function testEsquemasConPartesNumeradas(): void
    {
        $guia = (string) file_get_contents(self::$salida . '/guias/descalcificador-no-gasta-sal/index.html');
        $this->assertSame(1, substr_count($guia, '<figure class="esquema">'));
        $figura = explode('</figure>', explode('<figure class="esquema">', $guia)[1])[0];
        $this->assertSame(6, substr_count($figura, '<circle '), 'Un número por parte');
        $this->assertSame(3, substr_count($guia, 'esquema__parte--suave'), 'Tres partes sin resaltar en la leyenda');
        $this->assertMatchesRegularExpression('#<img src="/assets/img/esquema-descalcificador\.webp\?v=[0-9a-f]+" alt="[^"]{40,}" width="\d+" height="\d+" loading="lazy"#', $guia);
        $servicio = (string) file_get_contents(self::$salida . '/osmosis-inversa/index.html');
        $this->assertStringContainsString('Partes de un equipo de ósmosis', $servicio);
        $this->assertStringNotContainsString('esquema__parte--suave', $servicio, 'Sin «destaca» se resaltan todas');
        foreach (json_decode((string) file_get_contents(dirname(__DIR__) . '/data/esquemas.json'), true) as $clave => $e) {
            $this->assertFileExists(dirname(__DIR__) . "/assets/img/esquema-$clave.webp");
            foreach ($e['partes'] as $p) {
                $this->assertTrue($p['x'] > 0 && $p['x'] < 100 && $p['y'] > 0 && $p['y'] < 100, "$clave/{$p['id']} dentro del dibujo");
            }
        }
        foreach (glob(self::$salida . '/guias/*/index.html') as $archivo) {
            $this->assertStringNotContainsString('[[', (string) file_get_contents($archivo), $archivo);
        }
    }

    public function testPaginaDentroDeOtraEnlazaConLaDeArriba(): void
    {
        $html = (string) file_get_contents(self::$salida . '/osmosis-inversa/flujo-directo/index.html');
        $this->assertStringContainsString('<a href="/osmosis-inversa/">', $html, 'Migas: Inicio > Ósmosis inversa > Flujo directo');
        $this->assertMatchesRegularExpression('#"@type":\s*"BreadcrumbList".*"position":\s*3#s', $html);
        $this->assertStringContainsString('/osmosis-inversa/flujo-directo/', (string) file_get_contents(self::$salida . '/osmosis-inversa/index.html'));
        $arriba = (string) file_get_contents(self::$salida . '/osmosis-inversa/index.html');
        $this->assertDoesNotMatchRegularExpression('#"@type":\s*"BreadcrumbList".*"position":\s*3#s', $arriba, 'La de arriba no tiene página madre');
    }

    public function testPaginaDeMunicipio(): void
    {
        $html = (string) file_get_contents(self::$salida . '/dureza-agua/barcelona/vilaprova-de-mar/index.html');
        $this->assertStringContainsString('<link rel="canonical" href="https://aguasincal.es/dureza-agua/barcelona/vilaprova-de-mar/">', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('Según la zona, va de 36 a 43 °fH', $html);
        $this->assertStringContainsString('BreadcrumbList', $html);
    }

    public function testArchivosDeServidor(): void
    {
        $this->assertFileExists(self::$salida . '/gestion-prueba/index.php');
        $this->assertFileExists(self::$salida . '/presupuesto/index.php');
        $this->assertStringContainsString("'/../aguasincal-app/app/bootstrap.php'", (string) file_get_contents(self::$salida . '/_app.php'));
        $htaccess = (string) file_get_contents(self::$salida . '/.htaccess');
        $this->assertStringContainsString('RewriteRule (^|/)_ - [F]', $htaccess);
        $this->assertStringContainsString('Content-Security-Policy', $htaccess);
        $this->assertStringNotContainsString('X-Robots-Tag', $htaccess, 'Sin modo vista previa no se bloquea la indexación');
        $indice = json_decode((string) file_get_contents(self::$salida . '/datos/municipios.json'), true);
        $this->assertContains('Vilaprova de Mar', array_column($indice, 'n'));
        $agua = json_decode((string) file_get_contents(self::$salida . '/datos/agua-beber.json'), true);
        $this->assertSame(['cloruro', 'sodio', 'nitrato', 'cloro_libre'], array_keys($agua['habitual']));
        $robots = (string) file_get_contents(self::$salida . '/robots.txt');
        $this->assertStringContainsString('Disallow: /accion/', $robots);
        $this->assertStringNotContainsString('Disallow: /presupuesto/', $robots, 'Google tiene que poder leer el noindex del formulario');
    }

    public function testPaginasLegalesConDatosDelTitular(): void
    {
        $aviso = (string) file_get_contents(self::$salida . '/aviso-legal/index.html');
        $this->assertStringNotContainsString('PENDIENTE', $aviso);
        $this->assertStringContainsString('Edgar Ponce Anducas', $aviso);
        $this->assertStringContainsString('class="email-protegido"', $aviso);
        $this->assertStringNotContainsString('info@aguasincal.es', $aviso, 'El email no aparece en claro (spam)');
        $this->assertStringNotContainsString('mailto:', $aviso);
        $quienes = (string) file_get_contents(self::$salida . '/quienes-somos/index.html');
        $this->assertStringContainsString('<link rel="canonical"', $quienes, 'Quiénes somos ya es indexable');
    }

    public function testModoVistaPrevia(): void
    {
        $raiz = dirname(__DIR__);
        $salida = sys_get_temp_dir() . '/aguasincal-previa-' . bin2hex(random_bytes(4));
        $app = new App($raiz, sys_get_temp_dir(), ['entorno' => 'build', 'contacto' => ['telefono' => '600 12 34 56', 'whatsapp' => '611223344']]);
        $informe = (new Generador($app, [
            'salida' => $salida, 'app' => '../../aguasincal-app', 'panel' => 'gestion', 'noindex' => true, 'hoy' => '2026-10-05',
            'datos' => $raiz . '/tests/fixtures/data',
        ]))->generar();
        $this->assertSame([], $informe->errores);
        $this->assertStringContainsString("'/../../aguasincal-app/app/bootstrap.php'", (string) file_get_contents($salida . '/_app.php'), 'Raíz del dominio a dos niveles');
        foreach (['/index.html', '/quienes-somos/index.html', '/dureza-agua/barcelona/vilaprova-de-mar/index.html'] as $archivo) {
            $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', (string) file_get_contents($salida . $archivo));
        }
        $this->assertStringContainsString('Header always set X-Robots-Tag "noindex, nofollow"', (string) file_get_contents($salida . '/.htaccess'));
        $this->assertStringNotContainsString('Sitemap:', (string) file_get_contents($salida . '/robots.txt'));

        // Teléfono y WhatsApp solo en páginas de zonas cubiertas.
        $servicio = (string) file_get_contents($salida . '/descalcificadores/index.html');
        $this->assertStringContainsString('href="tel:+34600123456"', $servicio);
        $this->assertStringContainsString('https://wa.me/34611223344', $servicio);
        $guia = (string) file_get_contents($salida . '/guias/agua-dura-que-es/index.html');
        $this->assertStringNotContainsString('tel:+', $guia);
        $this->assertStringNotContainsString('wa.me', $guia);
    }

    public function testIndexNowPublicaLaClaveYSoloAvisaDePaginasDelSitemap(): void
    {
        $clave = (require dirname(__DIR__) . '/config/site.php')['indexnow_clave'];
        $this->assertSame($clave, file_get_contents(self::$salida . '/' . $clave . '.txt'));

        $base = 'https://aguasincal.es';
        $urls = \AguaSinCal\Build\IndexNow::urls([
            './index.html',
            './guias/agua-dura-que-es/index.html',
            './dureza-agua/barcelona/barcelona/index.html',
            './404.html',                // no es una página del sitemap
            './assets/css/web.css',      // no es una página
            './no-existe/index.html',    // no está en el sitemap
            './guias/agua-dura-que-es/index.html', // repetida
        ], self::$salida, $base);
        $this->assertSame([
            "$base/",
            "$base/guias/agua-dura-que-es/",
            "$base/dureza-agua/barcelona/barcelona/",
        ], $urls);

        $cuerpo = json_decode(\AguaSinCal\Build\IndexNow::cuerpo($urls, $base, $clave), true);
        $this->assertSame('aguasincal.es', $cuerpo['host']);
        $this->assertSame("$base/$clave.txt", $cuerpo['keyLocation']);
    }
}
