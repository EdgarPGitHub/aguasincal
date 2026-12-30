<?php
declare(strict_types=1);

namespace AguaSinCal\Tests;

use PHPUnit\Framework\TestCase;

final class NotificacionesTest extends TestCase
{
    use Apoyo;

    public function testAvisoAlTitularConEnlacesFirmadosSoloEnZonaActiva(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app);
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2(['servicio' => 'osmosis-inversa', 'tipo' => 'hosteleria', 'cp' => '29600', 'nombre' => 'Bar Prueba', 'telefono' => '612345678', 'acepto' => '1']);
        $activo = $leads->obtener($leads->crear($datos, ['modo' => 'activo', 'profesional' => ['id' => $pro]], []));
        $espera = $leads->obtener($leads->crear($datos, ['modo' => 'espera', 'profesional' => null], []));

        $notif = $app->notificaciones();
        $this->assertTrue($notif->avisarTitular($activo, time()));
        $this->assertTrue($notif->avisarTitular($espera, time()));
        $correos = array_map('file_get_contents', $this->correos());
        sort($correos);
        $todo = implode("\n----\n", $correos);
        $this->assertSame(2, substr_count($todo, 'To: titular@ejemplo.test'));
        $this->assertSame(1, substr_count($todo, 'Enviar al profesional por email: https://aguasincal.test/accion/?t='), 'Solo el lead activo lleva el botón de envío');
        $this->assertStringContainsString('LISTA DE ESPERA', $todo);

        preg_match('#accion/\?t=(\S+)#', $todo, $m);
        $datosToken = $app->firma()->verificar($m[1], time());
        $this->assertSame('enviar_email', $datosToken['a']);
    }

    public function testSiElCorreoFallaLaSolicitudSeReintentaSola(): void
    {
        $malo = ['correo' => ['transporte' => 'smtp', 'host' => '127.0.0.1', 'puerto' => 1, 'usuario' => 'x@ejemplo.test', 'clave' => 'x']];
        $this->tmp = sys_get_temp_dir() . '/aguasincal-test-' . bin2hex(random_bytes(4));
        mkdir($this->tmp);
        $db = ['db' => ['dsn' => 'sqlite:' . $this->tmp . '/p.sqlite']];
        $app = $this->app($malo + $db);
        $pro = $this->profesional($app, ['envio_automatico' => 1]);
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2(['servicio' => 'descalcificadores', 'tipo' => 'particular', 'cp' => '08201', 'nombre' => 'Ana', 'telefono' => '612345678', 'email' => 'ana@cliente.test', 'mensaje' => 'Quiero un descalcificador', 'acepto' => '1']);
        $id = $leads->crear($datos, ['modo' => 'activo', 'profesional' => ['id' => $pro]], []);
        $antes = ini_set('error_log', $this->tmp . '/errores.txt');
        $this->assertFalse($app->entregas()->procesar($id, false, time()));
        ini_set('error_log', (string) $antes);
        $this->assertNull($leads->obtener($id)['avisado']);
        $this->assertSame('nuevo', $leads->obtener($id)['estado']);

        $app = $this->app($db); // el correo vuelve a funcionar
        $this->assertSame(0, $app->entregas()->reintentar(time()), 'Todavía puede seguir en marcha el primer envío');
        $this->assertSame(1, $app->entregas()->reintentar(time() + 700));
        $this->assertSame('enviado', $app->leads()->obtener($id)['estado']);
        $todo = implode("\n", array_map('file_get_contents', $this->correos()));
        foreach (['pro@ejemplo.test', 'titular@ejemplo.test', 'ana@cliente.test'] as $para) {
            $this->assertStringContainsString("To: $para\r\n", $todo);
        }
        $this->assertSame(0, $app->entregas()->reintentar(time() + 1400), 'No se repite');
        $this->assertCount(3, $this->correos());
    }

    public function testLasConfirmacionesAUnMismoEmailTienenLimite(): void
    {
        $app = $this->app();
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2(['servicio' => 'descalcificadores', 'tipo' => 'particular', 'cp' => '08201', 'nombre' => 'Ana', 'telefono' => '612345678', 'email' => 'ana@cliente.test', 'mensaje' => 'Quiero un descalcificador', 'acepto' => '1']);
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($app->entregas()->procesar($leads->crear($datos, ['modo' => 'espera', 'profesional' => null], []), false, time()));
        }
        $para = fn (string $e) => count(array_filter($this->correos(), fn ($f) => str_contains((string) file_get_contents($f), "To: $e\r\n")));
        $this->assertSame(\AguaSinCal\Entregas::MAX_CONFIRMACIONES, $para('ana@cliente.test'));
        $this->assertSame(5, $para('titular@ejemplo.test'), 'Las solicitudes llegan todas');
    }

    public function testConMuchasSolicitudesSeguidasSoloAvisaAlTitular(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app, ['envio_automatico' => 1]);
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2(['servicio' => 'descalcificadores', 'tipo' => 'particular', 'cp' => '08201', 'nombre' => 'Ana', 'telefono' => '612345678', 'email' => 'ana@cliente.test', 'mensaje' => 'Quiero un descalcificador', 'acepto' => '1']);
        $crear = fn (int $i) => $leads->crear(['email' => "c$i@cliente.test"] + $datos, ['modo' => 'activo', 'profesional' => ['id' => $pro]], []);
        for ($i = 1; $i < \AguaSinCal\Entregas::FRENO_HORA; $i++) {
            $crear($i);
        }
        $this->assertTrue($app->entregas()->procesar($id = $crear(20), false, time()));
        $this->assertSame('enviado', $leads->obtener($id)['estado'], 'Hasta el límite, todo normal');
        $antes = count($this->correos());
        $this->assertTrue($app->entregas()->procesar($id = $crear(21), false, time()));
        $this->assertSame('nuevo', $leads->obtener($id)['estado']);
        $this->assertCount($antes + 1, $this->correos(), 'Solo el aviso al titular');
        $this->assertStringContainsString('muchas solicitudes seguidas', implode('', array_map('file_get_contents', $this->correos())));

        for ($i = 22; $i <= \AguaSinCal\Entregas::MAX_AVISOS_HORA + 1; $i++) {
            $id = $crear($i);
        }
        $log = ini_set('error_log', $this->tmp . '/errores.txt');
        $this->assertFalse($app->entregas()->procesar($id, false, time()));
        ini_set('error_log', (string) $log);
        $this->assertNull($leads->obtener($id)['avisado'], 'Espera al reintento');
    }

    public function testAlResponderElProfesionalEscribeAlCliente(): void
    {
        $app = $this->app();
        $proId = $this->profesional($app);
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2(['servicio' => 'descalcificadores', 'tipo' => 'particular', 'cp' => '08201', 'nombre' => 'Ana', 'telefono' => '612345678', 'personas' => '4', 'acepto' => '1']);
        $lead = $leads->obtener($leads->crear($datos, ['modo' => 'activo', 'profesional' => ['id' => $proId]], []));
        $this->assertTrue($app->notificaciones()->enviarAProfesional($lead, $app->profesionales()->obtener($proId)));
        $correo = (string) file_get_contents($this->correos()[0]);
        $this->assertStringContainsString('To: pro@ejemplo.test', $correo);
        $this->assertStringContainsString("Reply-To: titular@ejemplo.test\r\n", $correo, 'Sin email del cliente, la respuesta llega al titular');
        $this->assertStringContainsString('no ha dejado email: contacta por teléfono', $correo);
        $this->assertStringContainsString('Personas:   4', $correo);
        $this->assertStringContainsString('612345678', $app->notificaciones()->textoWhatsapp($lead));

        $lead = $leads->obtener($leads->crear(['email' => 'ana@cliente.test'] + $datos, ['modo' => 'activo', 'profesional' => ['id' => $proId]], []));
        $this->assertTrue($app->notificaciones()->enviarAProfesional($lead, $app->profesionales()->obtener($proId)));
        $correo = implode('', array_filter(array_map('file_get_contents', $this->correos()), fn ($c) => str_contains($c, 'ana@cliente.test')));
        $this->assertStringContainsString("To: pro@ejemplo.test\r\n", $correo);
        $this->assertStringContainsString("Reply-To: ana@cliente.test\r\n", $correo);
        $this->assertStringContainsString("Bcc: titular@ejemplo.test\r\n", $correo);
        $this->assertStringContainsString('tu respuesta le llega directamente al cliente', $correo);
        $this->assertStringContainsString('escríbenos a titular@ejemplo.test con el motivo', $correo);
    }

    public function testEnvioAutomaticoATodosSusEmailsConCopiaAlTitular(): void
    {
        $app = $this->app(['leads_copia' => 'copias@ejemplo.test']);
        $notif = $app->notificaciones();
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2(['servicio' => 'osmosis-inversa', 'tipo' => 'particular', 'cp' => '08201', 'nombre' => 'Ana', 'telefono' => '612345678', 'municipio' => 'Sabadell', 'acepto' => '1']);

        $manual = $app->directorio()->porId($this->profesional($app));
        $lead = $leads->obtener($leads->crear($datos, ['modo' => 'activo', 'profesional' => $manual], []));
        $this->assertFalse($notif->enviarAlLlegar($lead, $manual, false), 'Sin activarlo, no sale nada solo');
        $this->assertFalse($notif->enviarAlLlegar($lead, $manual, true), 'Tampoco si la eligen y no ha confirmado su email');
        $this->assertFalse($notif->enviarAlLlegar($lead, null, false));
        $this->assertSame([], $this->correos());

        $id = $this->profesional($app, ['emails_extra' => 'ventas@ejemplo.test, PRO@ejemplo.test', 'envio_automatico' => 1]);
        $pro = $app->profesionales()->obtener($id);
        $espera = $leads->obtener($leads->crear($datos, ['modo' => 'espera', 'profesional' => null], []));
        $this->assertFalse($notif->enviarAlLlegar($espera, $pro, false), 'La lista de espera no se cede nunca sola');
        $lead = $leads->obtener($leads->crear($datos, ['modo' => 'activo', 'profesional' => $pro], []));
        $this->assertTrue($notif->enviarAlLlegar($lead, $pro, false));
        $correo = (string) file_get_contents($this->correos()[0]);
        $this->assertStringContainsString("To: pro@ejemplo.test, ventas@ejemplo.test\r\n", $correo, 'A los dos, sin repetir');
        $this->assertStringContainsString("Bcc: copias@ejemplo.test\r\n", $correo);
        $this->assertStringContainsString("Reply-To: copias@ejemplo.test\r\n", $correo);
        $this->assertStringContainsString('Subject: Cliente de AguaSinCal.es nº ' . $lead['id'] . ': ósmosis inversa en Sabadell (08201)', $correo);

        $leads->marcarEnviado((int) $lead['id'], $id);
        $notif->avisarTitular($leads->obtener((int) $lead['id']), time());
        $aviso = implode('', array_filter(array_map('file_get_contents', $this->correos()), fn ($c) => str_contains($c, 'To: titular@ejemplo.test')));
        $this->assertStringContainsString('YA ENVIADO a Aguas Prueba', $aviso);
        $this->assertStringNotContainsString('Enviar al profesional', $aviso);

        $app->directorio()->asignarEmail($id, 'nuevo@ejemplo.test');
        $this->assertFalse($notif->enviarAlLlegar($lead, $app->profesionales()->obtener($id), false), 'Un email nuevo sin confirmar no recibe nada solo');
    }

    public function testValidaLosOtrosEmails(): void
    {
        $base = ['nombre_comercial' => 'Aguas', 'email' => 'a@ejemplo.test'];
        [$datos, $errores] = \AguaSinCal\Profesionales::validar($base + ['emails_extra' => ' b@ejemplo.test ; c@ejemplo.test ']);
        $this->assertSame([], $errores);
        $this->assertSame('b@ejemplo.test, c@ejemplo.test', $datos['emails_extra']);
        $this->assertArrayHasKey('emails_extra', \AguaSinCal\Profesionales::validar($base + ['emails_extra' => 'esto no'])[1]);
        $this->assertArrayHasKey('email', \AguaSinCal\Profesionales::validar(['email' => '', 'envio_automatico' => '1'] + $base)[1]);
    }
}
