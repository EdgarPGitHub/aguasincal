<?php
declare(strict_types=1);

namespace AguaSinCal\Tests;

use AguaSinCal\App;
use AguaSinCal\Directorio;
use AguaSinCal\Municipios;
use PHPUnit\Framework\TestCase;

final class DirectorioTest extends TestCase
{
    use Apoyo;

    private function ficha(array $cambios = []): array
    {
        return $cambios + [
            'nombre_comercial' => 'Aguas Prueba',
            'municipio' => 'Badalona',
            'provincia' => '08',
            'servicios' => ['descalcificadores', 'osmosis-inversa'],
            'radio_km' => '25',
            'descripcion' => 'Instalación y mantenimiento de descalcificadores.',
            'telefono' => '600 11 22 33',
            'web' => 'aguasprueba.example',
            'email' => 'empresa@ejemplo.test',
        ];
    }

    private function publicar(App $app, array $cambios = [], array $admin = []): int
    {
        $d = $app->directorio();
        [$datos, $errores] = $d->validarFicha($this->ficha($cambios), true);
        $this->assertSame([], $errores);
        $id = $d->alta($datos);
        $d->guardarAdmin($id, $admin + ['origen' => 'empresa', 'ficha' => 'publicada', 'destacada_hasta' => null, 'prioridad' => 0, 'verificada' => 0]);
        return $id;
    }

    public function testBuscaMunicipiosSinTildesNiArticulos(): void
    {
        $m = $this->app()->municipios();
        $this->assertSame('08101', $m->buscar('hospitalet de llobregat')[0]['ine']);
        $this->assertSame('29067', $m->buscar('Malaga')[0]['ine']);
        $this->assertSame('03014', $m->buscar('alicante')[0]['ine'], 'Nombres bilingües: vale cualquiera de las dos formas');
        $this->assertSame([], $m->buscar('x'));
        foreach (['Esplugas' => '08077', 'Martorellas' => '08115', 'San Cugat' => '08205', 'Tarrasa' => '08279', 'Sardañola' => '08266', 'Lérida' => '25120', 'Villafranca del Panadés' => '08305'] as $escrito => $ine) {
            $this->assertSame([], $m->buscar($escrito));
            $this->assertSame($ine, $m->parecidos($escrito)[0]['ine'] ?? null, $escrito);
        }
        $this->assertSame([], $m->parecidos('xyzqwk'));
    }

    public function testValidaLaFichaYResuelveElMunicipio(): void
    {
        $d = $this->app()->directorio();
        [$datos, $errores] = $d->validarFicha($this->ficha(), true);
        $this->assertSame([], $errores);
        $this->assertSame('08015', $datos['municipio_ine']);
        $this->assertSame('https://aguasprueba.example', $datos['web']);
        $this->assertSame('600112233', $datos['telefono']);

        [, $errores] = $d->validarFicha($this->ficha(['servicios' => [], 'email' => 'no', 'descripcion' => 'Visítanos en www.spam.example']), true);
        $this->assertArrayHasKey('servicios', $errores);
        $this->assertArrayHasKey('email', $errores);
        $this->assertArrayHasKey('descripcion', $errores, 'Sin enlaces en la descripción');

        [, $errores, $sugerencias] = $d->validarFicha($this->ficha(['municipio' => 'Sant', 'provincia' => '08']), true);
        $this->assertArrayHasKey('municipio', $errores, 'Si es ambiguo, pide elegir');
        $this->assertNotEmpty($sugerencias);
    }

    public function testElPerfilDeGoogleSoloSeVeEnLasDestacadas(): void
    {
        foreach (['https://maps.app.goo.gl/abc123', 'https://www.google.com/maps/place/Prueba/@41.4,2.1,17z/data=!3m1', 'https://g.page/r/abc/review', 'https://www.google.es/maps?cid=123'] as $url) {
            $this->assertTrue(Directorio::esPerfilGoogle($url), $url);
        }
        foreach (['http://maps.app.goo.gl/abc', 'https://maps.app.goo.gl.malo.example/abc', 'https://www.google.com/url?q=https://malo.example', 'https://malo.example/www.google.com/maps/', 'javascript:alert(1)'] as $url) {
            $this->assertFalse(Directorio::esPerfilGoogle($url), $url);
        }
        $app = $this->app();
        [, $errores] = $app->directorio()->validarFicha($this->ficha(['google_url' => 'https://malo.example/']), true);
        $this->assertArrayHasKey('google_url', $errores);

        $url = 'https://maps.app.goo.gl/abc123';
        $this->publicar($app, ['nombre_comercial' => 'Con Estrella', 'google_url' => $url], ['destacada_hasta' => '2099-12-31']);
        $id = $this->publicar($app, ['nombre_comercial' => 'Gratuita', 'google_url' => $url]);
        $this->assertSame($url, $app->directorio()->porId($id)['google_url']);
        $m = $app->municipios()->obtener('08015');
        $html = [];
        foreach ($app->directorio()->para($m, '2026-12-23') as $e) {
            $html[$e['nombre_comercial']] = $app->twig()->render('components/empresa-acciones.twig', ['e' => $e]);
        }
        $this->assertStringContainsString($url, $html['Con Estrella']);
        $this->assertStringContainsString('Reseñas en Google', $html['Con Estrella']);
        $this->assertStringNotContainsString($url, $html['Gratuita']);
    }

    public function testElAltaQuedaPendienteYConSlugUnico(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        [$datos] = $d->validarFicha($this->ficha(), true);
        $a = $d->porId($d->alta($datos));
        $b = $d->porId($d->alta($datos));
        $this->assertSame('pendiente', $a['ficha']);
        $this->assertSame('empresa', $a['origen']);
        $this->assertSame('aguas-prueba-badalona', $a['slug']);
        $this->assertSame('aguas-prueba-badalona-2', $b['slug']);
        $this->assertNull($d->publicada('aguas-prueba-badalona'), 'Pendiente: no se ve');
    }

    public function testOrdenDestacadasPrimeroYLuegoPorCercania(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        $this->publicar($app, ['nombre_comercial' => 'Cerca', 'municipio' => 'Barcelona']);
        $this->publicar($app, ['nombre_comercial' => 'Lejos', 'municipio' => 'Sabadell', 'radio_km' => '50']);
        $this->publicar($app, ['nombre_comercial' => 'Pagada', 'municipio' => 'Badalona'], ['destacada_hasta' => '2026-12-31']);
        $this->publicar($app, ['nombre_comercial' => 'Caducada', 'municipio' => 'Badalona'], ['destacada_hasta' => '2026-01-31']);
        $this->publicar($app, ['nombre_comercial' => 'Fuera de radio', 'municipio' => 'Girona', 'provincia' => '17', 'radio_km' => '50']);

        $barcelona = $app->municipios()->obtener('08019');
        $orden = array_column($d->para($barcelona, '2026-11-12'), 'nombre_comercial');
        $this->assertSame(['Pagada', 'Cerca', 'Caducada', 'Lejos'], $orden);

        $soloOsmosis = $d->para($barcelona, '2026-11-12', 'filtros-agua');
        $this->assertSame([], $soloOsmosis, 'Filtra por servicio');
    }

    public function testComoMuchoDosDestacadasPorMunicipioLasMasCercanas(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        $m = $app->municipios();
        $vigente = ['destacada_hasta' => '2026-12-31'];
        foreach (['Tercera' => 'Terrassa', 'Segunda' => 'Sabadell', 'Primera' => 'Badalona'] as $nombre => $municipio) {
            $this->publicar($app, ['nombre_comercial' => $nombre, 'municipio' => $municipio], $vigente);
        }
        $this->publicar($app, ['nombre_comercial' => 'Gratuita', 'municipio' => 'Barcelona']);
        $this->publicar($app, ['nombre_comercial' => 'Suplente', 'municipio' => 'Girona', 'provincia' => '17', 'radio_km' => '10'], $vigente + ['provincias' => '08']);
        $ver = fn (string $ine, ?string $servicio = null) => array_map(fn ($e) => $e['nombre_comercial'] . ($e['destacada'] ? '*' : ''), $d->para($m->obtener($ine), '2026-11-12', $servicio));
        $this->assertSame(['Primera*', 'Segunda*', 'Gratuita', 'Tercera', 'Suplente'], $ver('08019'), 'La tercera y la suplente, por distancia y sin destacar');
        $contacto = array_column($d->para($m->obtener('08019'), '2026-11-12'), 'contacto', 'nombre_comercial');
        $this->assertSame(['Primera' => true, 'Segunda' => true, 'Gratuita' => false, 'Tercera' => true, 'Suplente' => true], $contacto);
        foreach (['Tercera' => true, 'Gratuita' => false] as $nombre => $conTelefono) {
            $e = array_values(array_filter($d->para($m->obtener('08019'), '2026-11-12'), fn ($x) => $x['nombre_comercial'] === $nombre))[0];
            $html = $app->twig()->render('components/empresa-tarjeta.twig', ['e' => $e, 'm' => null, 'servicios_lista' => $app->servicios()]);
            $this->assertSame($conTelefono, str_contains($html, 'tel:600112233'), $nombre);
            $this->assertStringNotContainsString('Destacada', $html);
        }
        $this->assertSame('Tercera*', $ver('08279')[0], 'En su ciudad sí se destaca');
        $this->assertSame(['Suplente*'], $ver('17079'));
    }

    public function testLaDeRespaldoSoloSeDestacaEnLosHuecosDeSusProvincias(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        $vigente = ['destacada_hasta' => '2026-12-31'];
        $this->publicar($app, ['nombre_comercial' => 'Zona Terrassa', 'municipio' => 'Terrassa'], $vigente);
        $this->publicar($app, ['nombre_comercial' => 'Respaldo', 'municipio' => 'Sabadell', 'radio_km' => '10'], $vigente + ['provincias' => '08,17']);
        $this->publicar($app, ['nombre_comercial' => 'Respaldo caducado', 'municipio' => 'Sabadell', 'radio_km' => '10'], ['destacada_hasta' => '2026-01-31', 'provincias' => '17']);
        $this->publicar($app, ['nombre_comercial' => 'Local Girona', 'municipio' => 'Girona', 'provincia' => '17', 'radio_km' => '10']);
        $hoy = '2026-11-12';
        $m = $app->municipios();

        $girona = $d->para($m->obtener('17079'), $hoy);
        $this->assertSame(['Respaldo', 'Local Girona'], array_column($girona, 'nombre_comercial'), 'En un hueco sale la de respaldo, primero');
        $this->assertTrue($girona[0]['respaldo']);
        $this->assertSame(1, Directorio::locales($girona), 'La de respaldo no cuenta para indexar la página');

        $terrassa = array_column($d->para($m->obtener('08279'), $hoy), 'nombre_comercial');
        $this->assertSame(['Zona Terrassa', 'Respaldo', 'Respaldo caducado'], $terrassa, 'Con destacada de la zona, la de respaldo es una más, como la caducada');
        $this->assertSame([true, false, false], array_column($d->para($m->obtener('08279'), $hoy), 'destacada'));
        $this->assertSame(2, Directorio::locales($d->para($m->obtener('08279'), $hoy)));

        $this->assertSame([], $d->para($m->obtener('25120'), $hoy), 'Lleida no está entre sus provincias');
        $sabadell = array_column($d->para($m->obtener('08187'), $hoy), 'nombre_comercial');
        $this->assertSame(['Zona Terrassa', 'Respaldo', 'Respaldo caducado'], $sabadell, 'En su propia ciudad no desaparece, pero no tapa a la de la zona');

        $this->assertSame('Respaldo', $d->destacadaDeZona('girona', '17', $hoy)['nombre_comercial'] ?? null);
        $this->assertSame('Zona Terrassa', $d->destacadaDeZona('Terrassa', '08', $hoy)['nombre_comercial'] ?? null);
        $this->assertNull($d->destacadaDeZona('Lleida', '25', $hoy));
        $this->assertNull($d->destacadaDeZona('', '08', $hoy));
    }

    public function testCambiarLaDireccionDeUnaFichaConservaLaAntigua(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        $id = $this->publicar($app);
        $d->actualizarDireccion($id);
        $this->assertSame('aguas-prueba-badalona', $d->porId($id)['slug'], 'Si ya es la correcta, no cambia');
        $mover = function (string $municipio) use ($d, $id): string {
            $d->actualizarFicha($id, $d->validarFicha($this->ficha(['municipio' => $municipio]), true)[0]);
            $d->actualizarDireccion($id);
            return $d->porId($id)['slug'];
        };
        $this->assertSame('aguas-prueba-sabadell', $mover('Sabadell'));
        $this->assertSame($id, (int) $d->publicada('aguas-prueba-badalona')['id'], 'La antigua lleva a la ficha');
        $this->assertSame('aguas-prueba-sabadell', $d->publicada('aguas-prueba-badalona')['slug']);

        $otra = $this->publicar($app, ['email' => 'otra@ejemplo.test']);
        $this->assertSame('aguas-prueba-badalona-2', $d->porId($otra)['slug'], 'Una dirección antigua no se da a otra empresa');
        $this->assertSame('aguas-prueba-badalona', $mover('Badalona'), 'Puede volver a la suya');
        $this->assertSame($id, (int) $d->publicada('aguas-prueba-sabadell')['id']);
        $d->cambiarFicha($id, 'oculta');
        $this->assertNull($d->publicada('aguas-prueba-sabadell'), 'Oculta, tampoco se llega por la antigua');
    }

    public function testElRadioLimitaDondeAparece(): void
    {
        $app = $this->app();
        $this->publicar($app, ['nombre_comercial' => 'Local', 'municipio' => 'Sabadell', 'radio_km' => '10']);
        $d = $app->directorio();
        $this->assertCount(1, $d->para($app->municipios()->obtener('08187'), '2026-11-12'));
        $this->assertCount(0, $d->para($app->municipios()->obtener('08019'), '2026-11-12'), 'Barcelona está a más de 10 km de Sabadell');
    }

    public function testImportaSemillasSinPisarCambios(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        $csv = sys_get_temp_dir() . '/empresas-' . bin2hex(random_bytes(3)) . '.csv';
        file_put_contents($csv, "slug;nombre;razon_social;municipio_ine;servicios;descripcion;web;telefono;email;radio_km\n"
            . "aguas-ejemplo-girona;Aguas Ejemplo;;17079;descalcificadores,inventado;;;;;25\n"
            . "sin-municipio;Nadie;;99999;descalcificadores;;;;;25\n");
        $this->assertSame(1, $d->importar($csv));
        $e = $d->publicada('aguas-ejemplo-girona');
        $this->assertSame('auto', $e['origen']);
        $this->assertSame(['descalcificadores'], $e['servicios']);

        // Corregir el archivo corrige la ficha mientras nadie la haya tocado.
        file_put_contents($csv, str_replace('17079;descalcificadores,inventado;;', '17155;descalcificadores,osmosis-inversa;;https://aguas.example/', file_get_contents($csv)));
        $this->assertSame(0, $d->importar($csv));
        $this->assertSame(['descalcificadores', 'osmosis-inversa'], $d->publicada('aguas-ejemplo-girona')['servicios']);
        $this->assertSame('https://aguas.example/', $d->publicada('aguas-ejemplo-girona')['web']);
        $this->assertSame('17155', $d->publicada('aguas-ejemplo-girona')['municipio_ine']);
        $app->db()->exec("UPDATE profesionales SET creado = '2026-01-01 00:00:00', actualizado = '2026-01-01 00:00:00'");

        // La empresa la edita; reimportar (aunque cambie el archivo) no la pisa ni la duplica.
        [$datos] = $d->validarFicha(['nombre_comercial' => 'Aguas Ejemplo Girona SL', 'municipio_ine' => '17079', 'servicios' => ['osmosis-inversa']], false);
        $d->actualizarFicha((int) $e['id'], $datos);
        file_put_contents($csv, "\n", FILE_APPEND);
        $this->assertSame(0, $d->importar($csv));
        $this->assertSame('Aguas Ejemplo Girona SL', $d->publicada('aguas-ejemplo-girona')['nombre_comercial']);
        $this->assertSame(['osmosis-inversa'], $d->publicada('aguas-ejemplo-girona')['servicios']);
        $this->assertSame('17079', $d->publicada('aguas-ejemplo-girona')['municipio_ine']);
        unlink($csv);
    }

    public function testRetirarUnaFichaDesdeElArchivoSoloSiNadieLaHaTocado(): void
    {
        $d = $this->app()->directorio();
        $csv = sys_get_temp_dir() . '/empresas-' . bin2hex(random_bytes(3)) . '.csv';
        $cab = "slug;nombre;razon_social;municipio_ine;servicios;descripcion;web;telefono;email;radio_km;retirada\n";
        $filas = fn (string $r) => "uno-girona;Uno;;17079;filtros-agua;;;;;25;$r\ndos-girona;Dos;;17079;filtros-agua;;;;;25;$r\n";
        file_put_contents($csv, $cab . $filas(''));
        $this->assertSame(2, $d->importar($csv));
        $d->marcarVerificada((int) $d->publicada('dos-girona')['id']);
        file_put_contents($csv, $cab . $filas('1') . "tres-girona;Tres;;17079;filtros-agua;;;;;25;1\n");
        $this->assertSame(0, $d->importar($csv), 'una retirada no se crea');
        $this->assertNull($d->publicada('uno-girona'));
        $this->assertNotNull($d->publicada('dos-girona'), 'la confirmada por la empresa no se toca');
        unlink($csv);
    }

    /** Una empresa sin confirmar en Terrassa, otra confirmada y una solicitud que espera a la primera. */
    private function espera(bool $conRespaldo): array
    {
        $app = $this->app();
        $d = $app->directorio();
        $sin = $this->publicar($app, ['nombre_comercial' => 'Sin Confirmar', 'municipio' => 'Terrassa']);
        $d->asignarEmail($sin, '');
        $otra = $this->publicar($app, ['nombre_comercial' => 'La Otra', 'municipio' => 'Sabadell', 'email' => 'otra@ejemplo.test']);
        $d->marcarVerificada($otra);
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2(['servicio' => 'descalcificadores', 'tipo' => 'particular', 'cp' => '08221', 'nombre' => 'Ana Cliente', 'telefono' => '612345678', 'email' => 'ana@ejemplo.test', 'acepto' => '1']);
        $id = $leads->crear($datos, ['modo' => 'activo', 'profesional' => $d->porId($sin), 'sin_confirmar' => true], ['respaldo_id' => $conRespaldo ? $otra : null]);
        return [$app, $sin, $otra, $id];
    }

    private function correosPara(string $email): string
    {
        return implode("\n", array_filter(array_map('file_get_contents', $this->correos()), fn ($c) => str_contains($c, 'To: ' . $email)));
    }

    public function testSiLaEmpresaNoHaConfirmadoElClienteElige(): void
    {
        [$app, $sin] = $this->espera(false);
        $slug = $app->directorio()->porId($sin)['slug'];
        $pedir = function (array $get) use ($app, $slug): string {
            $_GET = $get + ['servicio' => 'descalcificadores', 'cp' => '08221', 'tipo' => 'particular', 'empresa' => $slug];
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $html = (new \AguaSinCal\Controladores\Presupuesto($app))->manejar();
            $_GET = [];
            return $html;
        };
        $html = $pedir([]);
        $this->assertStringContainsString('Sin Confirmar todavía no ha confirmado su ficha', $html);
        $this->assertStringContainsString('La Otra, de Sabadell', $html);
        $this->assertStringNotContainsString('name="telefono"', $html, 'Aún no se piden datos');

        $html = $pedir(['via' => 'avisar']);
        $this->assertStringContainsString('los comunique a Sin Confirmar solo si confirma su correo', $html);
        $this->assertStringContainsString('acepto que paséis mi solicitud a La Otra', $html);
        $this->assertStringContainsString('name="via" value="avisar"', $html);

        $html = $pedir(['via' => 'otra']);
        $this->assertStringContainsString('Vas a pedir presupuesto a <b>La Otra</b>', $html);

        $html = $pedir(['cp' => '46001']);
        $this->assertStringNotContainsString('Que me responda otra empresa', $html, 'En otra provincia no hay a quién proponer');
        $app->directorio()->marcarVerificada($sin);
        $this->assertStringContainsString('Vas a pedir presupuesto a <b>Sin Confirmar</b>', $pedir([]));
    }

    public function testElAvisoALaEmpresaNoLlevaDatosDelClienteYAlConfirmarLosRecibe(): void
    {
        [$app, $sin,, $id] = $this->espera(true);
        $app->notificaciones()->avisarTitular($app->leads()->obtener($id), time());
        $aviso = $this->correosPara('titular@ejemplo.test');
        $this->assertStringContainsString('AVISAR A LA EMPRESA', $aviso);
        $this->assertStringNotContainsString('Enviar al profesional por email', $aviso);

        $token = $app->firma()->firmar(['a' => 'avisar_empresa', 'l' => $id], time() + 3600);
        $accion = function (string $metodo, array $post = []) use ($app, $token): string {
            $_SERVER['REQUEST_METHOD'] = $metodo;
            $_GET = ['t' => $token];
            $_POST = $metodo === 'POST' ? ['t' => $token] + $post : [];
            $html = (new \AguaSinCal\Controladores\Accion($app))->manejar();
            $_GET = $_POST = [];
            $_SERVER['REQUEST_METHOD'] = 'GET';
            return $html;
        };
        $this->assertStringContainsString('Esto es lo que recibirá', $accion('GET'));
        $this->assertStringContainsString('Escribe un correo válido', $accion('POST', ['email' => 'no']));
        $this->assertStringContainsString('Aviso enviado a Sin Confirmar', $accion('POST', ['email' => 'info@sin.test']));
        $correo = $this->correosPara('info@sin.test');
        $this->assertStringNotContainsString('Ana', $correo);
        $this->assertStringNotContainsString('612345678', $correo);
        $this->assertNull($app->leads()->obtener($id)['enviado']);

        $html = $this->editar($app, $sin, ['accion' => 'confirmar']);
        $this->assertStringContainsString('Completa tu ficha en 2 minutos', $html);
        preg_match_all('/<input type="hidden" name="(\w+)" value="([^"]*)">/', explode('</form>', explode('completar"', $html)[1])[0], $m);
        $campos = array_diff_key(array_combine($m[1], $m[2]), ['t' => 1]);
        $html = $this->editar($app, $sin, ['descripcion' => str_repeat('Instalamos equipos. ', 8), 'servicios' => ['descalcificadores']] + $campos);
        $this->assertStringContainsString('✓ Cambios guardados', $html, 'El formulario corto basta para guardar');
        $this->assertStringNotContainsString('Completa tu ficha en 2 minutos', $html);
        $this->assertTrue(Directorio::indexable($app->directorio()->porId($sin)));
        $this->assertStringContainsString('612345678', $this->correosPara('info@sin.test'));
        $lead = $app->leads()->obtener($id);
        $this->assertSame('enviado', $lead['estado']);
        $this->assertSame('', $lead['espera_empresa']);
        $this->assertSame(0, $app->esperas()->revisar(time() + 10 * 86400), 'Ya no pasa a la otra');
        $this->assertStringContainsString('Ya no hace falta avisar', $accion('GET'));
    }

    public function testSiNoConfirmaPasaALaQueAceptoElCliente(): void
    {
        [$app,, $otra, $id] = $this->espera(true);
        $this->assertSame(0, $app->esperas()->revisar(time() + 3600), 'Todavía no han pasado los días');
        $this->assertSame(1, $app->esperas()->revisar(time() + 5 * 86400));
        $lead = $app->leads()->obtener($id);
        $this->assertSame($otra, (int) $lead['profesional_id']);
        $this->assertSame('enviado', $lead['estado']);
        $this->assertStringContainsString('612345678', $this->correosPara('otra@ejemplo.test'));
        $this->assertStringContainsString('La Otra', $this->correosPara('ana@ejemplo.test'));
        $this->assertSame(0, $app->esperas()->revisar(time() + 6 * 86400));
    }

    public function testSiNoConfirmaYNoAceptoOtraNadieRecibeSusDatos(): void
    {
        [$app,,, $id] = $this->espera(false);
        $this->assertSame(1, $app->esperas()->revisar(time() + 5 * 86400));
        $this->assertSame('', $this->correosPara('otra@ejemplo.test'));
        $this->assertStringContainsString('no le hemos pasado tus datos', quoted_printable_decode($this->correosPara('ana@ejemplo.test')));
        $this->assertSame('vencida', $app->leads()->obtener($id)['espera_empresa']);
        $this->assertSame(0, $app->esperas()->revisar(time() + 6 * 86400), 'Solo se le avisa una vez');
    }

    public function testLosDosDiasSonLaborables(): void
    {
        $this->assertSame('2026-12-29T10:00:00+00:00', gmdate('c', \AguaSinCal\Esperas::vence('2026-12-25T10:00:00Z')), 'De viernes a martes');
        $this->assertSame('2026-12-24T10:00:00+00:00', gmdate('c', \AguaSinCal\Esperas::vence('2026-12-22T10:00:00Z')));
    }

    public function testUnCsvMalFormadoNoDejaTransaccionesAbiertas(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        $csv = sys_get_temp_dir() . '/empresas-mal-' . bin2hex(random_bytes(3)) . '.csv';
        file_put_contents($csv, "slug;nombre;municipio;servicios\nx;X;17079;descalcificadores\n");
        try {
            $d->importar($csv);
            $this->fail('Debería avisar de las columnas que faltan');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('municipio_ine', $e->getMessage());
        }
        $this->assertFalse($app->db()->inTransaction());
        // Lo que se guarde después en la misma petición se mantiene.
        $id = $this->publicar($app);
        $this->assertNotNull($d->porId($id));
        unlink($csv);
    }

    public function testMunicipioBilingueSeGuardaConSuNombreCompleto(): void
    {
        $d = $this->app()->directorio();
        [$datos, $errores] = $d->validarFicha($this->ficha(['municipio' => 'Alacant/Alicante', 'provincia' => '03']), true);
        $this->assertSame([], $errores);
        $this->assertSame('03014', $datos['municipio_ine']);
    }

    public function testNombreSinEnlacesNiSaltosDeLinea(): void
    {
        $d = $this->app()->directorio();
        [$datos, $errores] = $d->validarFicha($this->ficha(['nombre_comercial' => "Aguas\n\nURGENTE: entra en https://malo.example"]), true);
        $this->assertArrayHasKey('nombre_comercial', $errores);
        $this->assertStringNotContainsString("\n", $datos['nombre_comercial']);
        [, $errores] = $d->validarFicha($this->ficha(['servicios' => 'descalcificadores', 'municipio' => ['x']]), true);
        $this->assertArrayHasKey('servicios', $errores, 'Los campos con tipo incorrecto cuentan como vacíos');
    }

    public function testCambiarElEmailQuitaLaVerificacionYCaducaLosEnlaces(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        $id = $this->publicar($app, [], ['verificada' => 1]);
        $antes = Directorio::huellaEmail($d->porId($id)['email']);
        $d->asignarEmail($id, 'otra@ejemplo.test');
        $e = $d->porId($id);
        $this->assertSame(0, $e['verificada']);
        $this->assertNotSame($antes, Directorio::huellaEmail($e['email']));
    }

    public function testLaPrioridadInternaOrdenaDentroDeCadaGrupo(): void
    {
        $app = $this->app();
        $this->publicar($app, ['nombre_comercial' => 'Cerca', 'municipio' => 'Barcelona']);
        $this->publicar($app, ['nombre_comercial' => 'Mía', 'municipio' => 'Badalona'], ['prioridad' => 2]);
        $orden = array_column($app->directorio()->para($app->municipios()->obtener('08019'), '2026-11-12'), 'nombre_comercial');
        $this->assertSame(['Mía', 'Cerca'], $orden);
    }

    public function testFichaIndexableSoloConDescripcion(): void
    {
        $this->assertFalse(Directorio::indexable(['ficha' => 'publicada', 'descripcion' => 'Corta']));
        $this->assertTrue(Directorio::indexable(['ficha' => 'publicada', 'descripcion' => str_repeat('Texto útil. ', 12)]));
        $this->assertFalse(Directorio::indexable(['ficha' => 'pendiente', 'descripcion' => str_repeat('Texto útil. ', 12)]));
    }

    public function testDistanciaEntreMunicipios(): void
    {
        $m = $this->app()->municipios();
        $km = Municipios::distanciaKm($m->obtener('08019'), $m->obtener('08187'));
        $this->assertGreaterThan(15, $km);
        $this->assertLessThan(25, $km);
    }

    public function testLosEmailsDeTextoNoEscapanHtml(): void
    {
        $app = $this->app();
        $id = $this->publicar($app);
        $app->notificaciones()->avisarTitularEmpresa($app->directorio()->porId($id), 'alta', time());
        $correo = (string) file_get_contents($this->correos()[0]);
        $this->assertStringContainsString('?r=profesional&id=' . $id, $correo);
        $this->assertStringNotContainsString('&amp;', $correo);
    }

    public function testElAvisoDeCambiosDiceSiLaFichaSeVe(): void
    {
        $app = $this->app();
        $empresa = $app->directorio()->porId($this->publicar($app));
        foreach (['publicada' => 'los cambios ya están visibles', 'pendiente' => 'Sigue pendiente', 'oculta' => 'Está oculta'] as $ficha => $texto) {
            array_map('unlink', $this->correos());
            $app->notificaciones()->avisarTitularEmpresa(['ficha' => $ficha] + $empresa, 'cambios', time());
            $correo = (string) file_get_contents($this->correos()[0]);
            $this->assertStringContainsString($texto, $correo);
            // Los enlaces para publicar o descartar solo valen mientras está pendiente.
            $this->assertSame($ficha === 'pendiente', str_contains($correo, 'Revisar y publicar o descartar: '), $ficha);
        }
    }

    /** Página del directorio tal como la ve un visitante, o la redirección que hace. */
    private function ver(App $app, string $url): string
    {
        [$get, $servidor] = [$_GET, $_SERVER];
        $_SERVER['REQUEST_URI'] = $url;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        parse_str((string) parse_url($url, PHP_URL_QUERY), $_GET);
        try {
            return @(new \AguaSinCal\Controladores\Empresas($app))->manejar();
        } finally {
            [$_GET, $_SERVER] = [$get, $servidor];
        }
    }

    public function testCadaEmpresaSaleEnUnSoloGrupoYSinCambiarElOrden(): void
    {
        $e = fn (string $n, array $s) => ['nombre_comercial' => $n, 'servicios' => $s];
        $grupos = Directorio::agrupar([
            $e('Solo ósmosis', ['osmosis-inversa']), $e('Todo', ['osmosis-inversa', 'descalcificadores', 'filtros-agua']),
            $e('Filtros', ['filtros-agua']), $e('Descal', ['descalcificadores']),
        ]);
        $this->assertSame(
            ['descalcificadores' => ['Todo', 'Descal'], 'osmosis-inversa' => ['Solo ósmosis'], 'otras' => ['Filtros']],
            array_map(fn ($g) => array_column($g, 'nombre_comercial'), $grupos),
        );
    }

    public function testElTituloSoloPrometeLoQueHay(): void
    {
        $app = $this->app();
        $this->assertStringContainsString('<h1>Empresas de tratamiento de agua en Girona</h1>', $this->ver($app, '/empresas/girona/girona/'));
        $this->publicar($app, ['nombre_comercial' => 'Uno', 'municipio' => 'Girona', 'provincia' => '17', 'servicios' => ['osmosis-inversa']]);
        $this->assertStringContainsString('<h1>Empresas de ósmosis inversa en Girona</h1>', $this->ver($app, '/empresas/girona/girona/'));
        $this->publicar($app, ['nombre_comercial' => 'Dos', 'municipio' => 'Girona', 'provincia' => '17', 'servicios' => ['descalcificadores', 'mantenimiento-reparacion']]);
        $html = $this->ver($app, '/empresas/girona/girona/');
        $this->assertStringContainsString('<h1>Empresas de descalcificadores y ósmosis en Girona</h1>', $html);
        $this->assertStringContainsString('Empresas de descalcificadores en Girona</h2>', $html);
        $this->assertStringContainsString('Más empresas de ósmosis inversa en Girona</h2>', $html);
        $this->assertStringContainsString('<h1>Empresas de mantenimiento y reparación en Girona</h1>', $this->ver($app, '/empresas/girona/girona/?servicio=mantenimiento-reparacion'));
        $this->assertStringNotContainsString('?servicio=fuentes-agua-empresas', $html, 'Sin empresas de ese servicio, no se ofrece el filtro');
    }

    public function testUnaPoblacionSinNadaPropioNoSeOfreceAGoogle(): void
    {
        $app = $this->app();
        foreach (['Uno', 'Dos', 'Tres'] as $nombre) {
            $this->publicar($app, ['nombre_comercial' => $nombre, 'municipio' => 'Terrassa', 'servicios' => ['descalcificadores'], 'radio_km' => '10']);
        }
        $terrassa = $this->ver($app, '/empresas/barcelona/terrassa/');
        $this->assertStringNotContainsString('noindex', $terrassa, 'Con sede allí');
        $this->assertStringContainsString('3 empresas trabajan en Terrassa.', $terrassa);
        $this->assertStringContainsString('"@type":"ItemList","numberOfItems":3', $terrassa);
        $this->assertStringContainsString('<a href="/empresas/barcelona/rubi/">Rubí</a>', $terrassa, 'Poblaciones cercanas con empresas');
        $rubi = $this->ver($app, '/empresas/barcelona/rubi/');
        $this->assertStringContainsString('3 empresas trabajan en Rubí desde municipios cercanos.', $rubi);
        $this->assertStringContainsString('noindex', $rubi, 'Sin sede, sin datos del agua y sin búsquedas: la misma lista con otro nombre');
        $this->assertStringContainsString('¿Es alguna de estas?', $this->ver($app, '/empresas/?q=martorellas'));
    }

    public function testLaPaginaDeUnServicioSoloExisteEnElPilotoYConEmpresasSuficientes(): void
    {
        $app = $this->app();
        foreach (['Uno', 'Dos', 'Tres', 'Cuatro', 'Cinco'] as $i => $nombre) {
            $sitemap = $this->ver($app, '/sitemap-empresas.xml');
            $this->assertStringNotContainsString('/osmosis-inversa/', $sitemap, "Con $i empresas no llega al mínimo");
            $this->publicar($app, ['nombre_comercial' => $nombre, 'municipio' => 'Terrassa', 'servicios' => ['osmosis-inversa'], 'radio_km' => '10']);
        }
        $this->publicar($app, ['nombre_comercial' => 'Sin ósmosis', 'municipio' => 'Terrassa', 'servicios' => ['descalcificadores'], 'radio_km' => '10']);
        $ruta = '/empresas/barcelona/terrassa/osmosis-inversa/';
        $html = $this->ver($app, $ruta);
        $this->assertStringContainsString('<h1>Empresas de ósmosis inversa en Terrassa</h1>', $html);
        $this->assertStringContainsString('5 empresas de ósmosis inversa trabajan en Terrassa.', $html);
        $this->assertStringNotContainsString('Sin ósmosis</a>', $html);
        $this->assertStringNotContainsString('noindex', $html);
        $this->assertStringContainsString('servicio=osmosis-inversa&amp;origen=' . $ruta, $html, 'El presupuesto dice de qué página viene');
        $general = $this->ver($app, '/empresas/barcelona/terrassa/');
        $this->assertStringContainsString('href="' . $ruta . '"', $general);
        $this->assertStringContainsString($ruta . '</loc>', $this->ver($app, '/sitemap-empresas.xml'));
        // Matadepera (en la lista del sitemap) está al lado y no tiene empresas propias; Rubí no está en el piloto.
        $this->assertStringContainsString('/empresas/barcelona/matadepera/</loc>', $this->ver($app, '/sitemap-empresas.xml'));
        foreach (['/empresas/barcelona/matadepera/osmosis-inversa/', '/empresas/barcelona/terrassa/filtros-agua/', '/empresas/barcelona/terrassa/nada/'] as $otra) {
            $this->assertStringContainsString('Página no encontrada', $this->ver($app, $otra), $otra);
        }
    }

    /** Página de edición con el enlace del email, como la ve la empresa. */
    private function editar(App $app, int $id, array $post = []): string
    {
        $e = $app->directorio()->porId($id);
        $t = $app->firma()->firmar(['a' => 'editar_empresa', 'e' => $id, 'h' => Directorio::huellaEmail($e['email'])], time() + 3600);
        [$get, $antes, $servidor] = [$_GET, $_POST, $_SERVER];
        $_SERVER['REQUEST_URI'] = '/empresas/editar/?t=' . $t;
        $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
        $_GET = ['t' => $t];
        $_POST = $post ? $post + ['t' => $t] : [];
        try {
            return @(new \AguaSinCal\Controladores\Empresas($app))->manejar();
        } finally {
            [$_GET, $_POST, $_SERVER] = [$get, $antes, $servidor];
        }
    }

    public function testConfirmarElEmailSeVeYAvisaUnaVez(): void
    {
        $app = $this->app();
        $id = $this->publicar($app, [], ['ficha' => 'pendiente', 'origen' => 'empresa', 'destacada_hasta' => null, 'prioridad' => 0, 'verificada' => 0]);

        $html = $this->editar($app, $id);
        $this->assertStringContainsString('<h1>Confirma tu email</h1>', $html);
        $this->assertSame(0, (int) $app->directorio()->porId($id)['verificada'], 'Abrir el enlace no confirma: los antivirus abren enlaces solos');

        $html = $this->editar($app, $id, ['accion' => 'confirmar']);
        $this->assertStringContainsString('✓ Email confirmado', $html);
        $this->assertStringContainsString('Ya no tienes que hacer nada más', $html);
        $this->assertSame(1, (int) $app->directorio()->porId($id)['verificada']);

        $this->editar($app, $id, ['accion' => 'confirmar']);
        $this->assertCount(1, $this->correos(), 'Solo se avisa la primera vez');
        $this->assertStringContainsString('✓ Email confirmado', $this->editar($app, $id), 'Al volver a abrir el enlace se sigue viendo');
    }

    public function testGuardarCambiosTambienConfirmaElEmail(): void
    {
        $app = $this->app();
        $id = $this->publicar($app);
        $html = $this->editar($app, $id, $this->ficha(['nombre_comercial' => 'Aguas Nuevas']));
        $this->assertStringContainsString('✓ Cambios guardados', $html);
        $this->assertStringContainsString('Tu ficha está publicada', $html);
        $this->assertSame(1, (int) $app->directorio()->porId($id)['verificada']);

        $html = $this->editar($app, $id, $this->ficha(['servicios' => []]));
        $this->assertStringContainsString('No se han guardado los cambios', $html);
        $this->assertStringNotContainsString('✓', $html);
    }

    private function avisos(array $cambios, array $otras = []): string
    {
        $e = $cambios + ['nombre_comercial' => 'Aguas Prueba', 'razon_social' => '', 'descripcion' => 'Instalamos descalcificadores.', 'email' => 'hola@aguas.example',
            'web' => 'https://www.aguas.example/es/', 'telefono' => '600112233', 'verificada' => 1];
        return implode("\n", array_column(array_filter(\AguaSinCal\Revision::senales($e, $otras), fn ($s) => !$s['ok']), 'texto'));
    }

    public function testSenalesDeRevision(): void
    {
        $this->assertSame('', $this->avisos([]), 'Una ficha normal no tiene nada que mirar');
        $this->assertStringContainsString('email gratuito (gmail.com)', $this->avisos(['email' => 'aguas@gmail.com']));
        $this->assertStringContainsString('no es del dominio', $this->avisos(['email' => 'x@otraaguas.example']));
        $this->assertStringContainsString('no es del dominio', $this->avisos(['email' => 'x@guas.example']), 'Un final parecido no es el mismo dominio');
        $this->assertStringContainsString('sin confirmar', $this->avisos(['verificada' => 0]));
        $this->assertStringContainsString('casino', $this->avisos(['descripcion' => 'Agua y Casino online']));
        $this->assertStringContainsString('dentro del texto', $this->avisos(['descripcion' => 'Agua pura en ofertas.shop']));
        $this->assertStringContainsString('teléfono dentro', $this->avisos(['descripcion' => 'Agua. Llama al 600 11 22 33']));
        $this->assertStringContainsString('otro alfabeto', $this->avisos(['descripcion' => 'Agua вода']));
        $this->assertStringContainsString('mayúsculas', $this->avisos(['descripcion' => 'INSTALAMOS DESCALCIFICADORES EN TODA LA PROVINCIA']));
        $this->assertStringContainsString('no menciona', $this->avisos(['nombre_comercial' => 'Muebles Pepe', 'descripcion' => 'Sofás y mesas a medida.']));
        $this->assertSame('', $this->avisos(['nombre_comercial' => 'Aigües Núria', 'descripcion' => "Instal·lació d'osmosi i descalcificadors des de 1998-2026."]), 'El catalán y los años no son sospechosos');
    }

    public function testAvisaDeFichasRepetidas(): void
    {
        $app = $this->app();
        $a = $this->publicar($app);
        $b = $this->publicar($app, ['nombre_comercial' => 'Otra', 'telefono' => '+34 600112233', 'web' => 'www.aguasprueba.example/es', 'email' => 'otra@ejemplo.test']);
        $this->publicar($app, ['nombre_comercial' => 'Distinta', 'telefono' => '', 'web' => '', 'email' => 'distinta@ejemplo.test']);
        $otras = $app->directorio()->parecidas($app->directorio()->porId($b));
        $this->assertSame([[$a, ['teléfono', 'web']]], array_map(fn ($o) => [$o['id'], $o['coincide']], $otras));
        $app->directorio()->cambiarFicha($a, 'oculta');
        $this->assertSame([], $app->directorio()->parecidas($app->directorio()->porId($b)));
    }

    public function testLaRevisionEnsenaTodoYDejaPublicarODescartar(): void
    {
        $app = $this->app();
        $id = $this->publicar($app, ['descripcion' => 'Descalcificadores <b>a medida</b> & "ósmosis"'], ['ficha' => 'pendiente', 'origen' => 'empresa', 'destacada_hasta' => null, 'prioridad' => 0, 'verificada' => 0]);
        $abrir = function (string $accion, array $post = []) use ($app, $id): string {
            $t = $app->firma()->firmar(['a' => $accion, 'e' => $id], time() + 3600);
            [$get, $antes, $servidor] = [$_GET, $_POST, $_SERVER];
            $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
            [$_GET, $_POST] = $post ? [[], $post + ['t' => $t]] : [['t' => $t], []];
            try {
                return @(new \AguaSinCal\Controladores\Accion($app))->manejar();
            } finally {
                [$_GET, $_POST, $_SERVER] = [$get, $antes, $servidor];
            }
        };
        $html = $abrir('publicar_empresa');
        foreach (['Descalcificadores a medida &amp; &quot;ósmosis&quot;', 'https://aguasprueba.example', '600112233', 'empresa@ejemplo.test', 'Badalona', 'Email sin confirmar', 'value="descartar_empresa"'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        $this->assertSame('pendiente', $app->directorio()->porId($id)['ficha'], 'Abrir el enlace no publica');
        $abrir('publicar_empresa', ['decision' => 'descartar_empresa']);
        $this->assertSame('oculta', $app->directorio()->porId($id)['ficha']);
        $this->assertStringContainsString('ya no está pendiente', $abrir('publicar_empresa', ['decision' => 'publicar_empresa']));
        $this->assertSame('oculta', $app->directorio()->porId($id)['ficha']);
        $app->directorio()->cambiarFicha($id, 'pendiente');
        $abrir('descartar_empresa', ['decision' => 'publicar_empresa']);
        $this->assertSame('publicada', $app->directorio()->porId($id)['ficha']);

        $app->directorio()->cambiarFicha($id, 'pendiente');
        $this->assertStringNotContainsString('Tu ficha', $abrir('asignar_email', ['decision' => 'publicar_empresa']));
        $this->assertSame('pendiente', $app->directorio()->porId($id)['ficha'], 'El enlace de reclamación no sirve para publicar');
    }

    public function testElPanelPoneDelanteLasAltasPendientes(): void
    {
        $f = fn (string $n, string $ficha, string $origen, string $creado) => ['nombre_comercial' => $n, 'ficha' => $ficha, 'origen' => $origen, 'creado' => $creado];
        $orden = Directorio::ordenarParaPanel([
            $f('Auto B', 'publicada', 'auto', '2026-12-01'), $f('Alta vieja', 'publicada', 'empresa', '2026-12-10'), $f('Auto A', 'publicada', 'auto', '2026-11-01'),
            $f('Alta nueva', 'publicada', 'empresa', '2026-12-23'), $f('Pendiente', 'pendiente', 'empresa', '2026-12-05'),
        ]);
        $this->assertSame(['Pendiente', 'Alta nueva', 'Alta vieja', 'Auto A', 'Auto B'], array_column($orden, 'nombre_comercial'));

        $app = $this->app();
        $id = $this->publicar($app);
        $this->assertSame(0, $app->directorio()->numPendientes());
        $app->directorio()->cambiarFicha($id, 'pendiente');
        $this->assertSame(1, $app->directorio()->numPendientes());
    }

    public function testPublicarDesdeLaRevisionDelPanel(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        $id = $this->publicar($app, [], ['ficha' => 'pendiente', 'origen' => 'empresa', 'destacada_hasta' => null, 'prioridad' => 3, 'verificada' => 1]);
        $this->assertSame($id, $d->siguientePendiente());
        $d->publicarRevisada($id, 50, true, '2027-12-23');
        $e = $d->porId($id);
        $this->assertSame(['publicada', 50, 'propia', '2027-12-23', 3, 1], [$e['ficha'], (int) $e['radio_km'], $e['origen'], $e['destacada_hasta'], $e['prioridad'], $e['verificada']]);
        $this->assertNull($d->siguientePendiente());
        $d->cambiarFicha($id, 'oculta');
        $d->publicarRevisada($id, 10, false, null);
        $this->assertSame('oculta', $d->porId($id)['ficha'], 'Solo publica altas pendientes');

        $hoy = new \DateTimeImmutable('2026-12-23');
        $this->assertSame('2027-12-23', \AguaSinCal\Controladores\Panel::finDestacado(12, $hoy));
        $this->assertNull(\AguaSinCal\Controladores\Panel::finDestacado(0, $hoy));
        $this->assertNull(\AguaSinCal\Controladores\Panel::finDestacado(99, $hoy));
    }

    public function testDestacarUnaFichaYVolverAEllaTrasEntrar(): void
    {
        $app = $this->app();
        $id = $this->publicar($app, [], ['origen' => 'auto', 'ficha' => 'publicada', 'destacada_hasta' => null, 'prioridad' => 2, 'verificada' => 1]);
        $d = $app->directorio();
        $d->destacarFicha($id, '2027-12-23', true);
        $e = $d->porId($id);
        $this->assertSame(['propia', '2027-12-23', 2, 1, 'publicada'], [$e['origen'], $e['destacada_hasta'], $e['prioridad'], $e['verificada'], $e['ficha']]);
        $d->destacarFicha($id, null, false);
        $this->assertSame(['empresa', null], [$d->porId($id)['origen'], $d->porId($id)['destacada_hasta']]);

        $panel = \AguaSinCal\Controladores\Panel::class;
        $this->assertSame('?r=destacar&empresa=aguas-pepe-sabadell', $panel::urlDestino('destacar.aguas-pepe-sabadell'));
        $this->assertSame('?r=revisar&id=12', $panel::urlDestino('revisar.12'));
        foreach (['', 'salir.1', 'destacar.', 'destacar.//malo.example', "destacar.12\n", 'https://malo.example'] as $malo) {
            $this->assertSame('', $panel::urlDestino($malo), $malo);
        }
    }

    public function testReclamarConUnCorreoDelDominioDeSuWeb(): void
    {
        $r = fn (string $web, string $email, array $cambios = []) => Directorio::reclamable($cambios + ['web' => $web, 'verificada' => 0, 'ficha' => 'publicada'], $email);
        $this->assertTrue($r('http://www.Aguas.example/es/', 'Info@aguas.example'));
        foreach ([['https://aguas.example', 'x@guas.example'], ['https://aguas.example', 'x@aguas.example.malo.test'], ['https://tienda.aguas.example', 'x@aguas.example'],
            ['https://aguas.example', 'x@gmail.com'], ['', 'x@aguas.example'], ['https://gmail.com', 'x@gmail.com'], ['https://www.facebook.com/aguas', 'x@facebook.com'],
            ['https://sites.google.com/aguas', 'x@sites.google.com']] as [$web, $email]) {
            $this->assertFalse($r($web, $email), "$web $email");
        }
        $this->assertFalse($r('https://aguas.example', 'x@aguas.example', ['verificada' => 1]), 'Una ficha confirmada ya tiene dueño');
        $this->assertFalse($r('https://aguas.example', 'x@aguas.example', ['ficha' => 'oculta']));
    }

    public function testLaReclamacionSoloCambiaLaFichaAlConfirmar(): void
    {
        $app = $this->app();
        $d = $app->directorio();
        $id = $this->publicar($app, ['web' => 'https://aguas.example', 'email' => 'viejo@ejemplo.test'], ['origen' => 'auto', 'ficha' => 'publicada', 'destacada_hasta' => null, 'prioridad' => 0, 'verificada' => 0]);
        $pedir = function (string $ruta, array $get, array $post = []) use ($app): string {
            [$g, $p, $r, $s] = [$_GET, $_POST, $_REQUEST, $_SERVER];
            [$_GET, $_POST, $_REQUEST] = [$get, $post, $get + $post];
            $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
            $_SERVER['REQUEST_URI'] = $ruta;
            $_SERVER['REMOTE_ADDR'] = '192.0.2.7';
            try {
                return @(new \AguaSinCal\Controladores\Empresas($app))->manejar();
            } finally {
                [$_GET, $_POST, $_REQUEST, $_SERVER] = [$g, $p, $r, $s];
            }
        };
        $slug = $d->porId($id)['slug'];
        $this->assertStringContainsString('@aguas.example', $pedir('/empresas/acceso/', ['empresa' => $slug]), 'Se explica antes de pedirlo');
        $pide = fn (string $email) => $pedir('/empresas/acceso/', [], ['empresa' => $slug, 'email' => $email, 'token' => $app->tokenFormulario()->emitir(time() - 60)]);

        $html = $pide('info@aguas.example');
        $this->assertStringContainsString('info@<wbr>aguas.example', $html);
        $this->assertStringContainsString('al momento', $html);
        $this->assertCount(1, $this->correos(), 'Solo el enlace a la empresa, sin aviso de revisión');
        $this->assertSame('viejo@ejemplo.test', $d->porId($id)['email'], 'Pedirlo no cambia la ficha');

        $t = $app->firma()->firmar(['a' => 'reclamar_empresa', 'e' => $id, 'm' => 'info@aguas.example'], time() + 3600);
        $this->assertStringContainsString('Confirmar mi email', $pedir('/empresas/editar/', ['t' => $t]));
        $this->assertSame(['viejo@ejemplo.test', 0], [$d->porId($id)['email'], (int) $d->porId($id)['verificada']], 'Abrir el enlace no cambia la ficha');
        $this->assertStringContainsString('Email confirmado', $pedir('/empresas/editar/', [], ['t' => $t, 'accion' => 'confirmar']));
        $this->assertSame(['info@aguas.example', 1], [$d->porId($id)['email'], (int) $d->porId($id)['verificada']]);
        $this->assertStringContainsString('Guardar cambios', $pedir('/empresas/editar/', ['t' => $t]), 'El mismo enlace sirve para completar la ficha');

        $otro = $app->firma()->firmar(['a' => 'reclamar_empresa', 'e' => $id, 'm' => 'otro@aguas.example'], time() + 3600);
        $this->assertStringContainsString('no es válido', $pedir('/empresas/editar/', [], ['t' => $otro, 'accion' => 'confirmar']));
        $this->assertSame('info@aguas.example', $d->porId($id)['email'], 'Confirmada, ya no se puede quitar con otro correo');
        $this->assertStringContainsString('revisaremos tu petición', $pide('otro@aguas.example'));
    }
}
