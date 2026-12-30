<?php
declare(strict_types=1);

namespace AguaSinCal\Tests;

use AguaSinCal\Leads;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LeadsTest extends TestCase
{
    use Apoyo;

    private function paso2(array $extra = []): array
    {
        return $extra + [
            'servicio' => 'descalcificadores', 'tipo' => 'particular', 'cp' => '08201',
            'nombre' => 'Ana', 'telefono' => '612 345 678', 'email' => 'ana@ejemplo.test',
            'mensaje' => 'Quiero un descalcificador', 'acepto' => '1',
        ];
    }

    public function testElCodigoPostalDeterminaLaProvincia(): void
    {
        $leads = $this->app()->leads();
        [$datos, $errores] = $leads->validarPaso1(['servicio' => 'osmosis-inversa', 'tipo' => 'empresa', 'cp' => '29600']);
        $this->assertSame([], $errores);
        $this->assertSame('29', $datos['provincia']);
    }

    #[DataProvider('cpNoValidos')]
    public function testRechazaCodigosPostalesNoValidos(string $cp): void
    {
        [, $errores] = $this->app()->leads()->validarPaso1(['servicio' => 'descalcificadores', 'cp' => $cp]);
        $this->assertArrayHasKey('cp', $errores);
    }

    public static function cpNoValidos(): array
    {
        return [['0820'], ['99999'], ['00123'], ['abcde'], ['']];
    }

    #[DataProvider('telefonos')]
    public function testNormalizaTelefonos(string $entrada, ?string $esperado): void
    {
        $this->assertSame($esperado, Leads::normalizarTelefono($entrada));
    }

    public static function telefonos(): array
    {
        return [
            ['612 345 678', '612345678'],
            ['+34 612-345-678', '612345678'],
            ['0034612345678', '612345678'],
            ['932.123.456', '932123456'],
            ['+44 7911 123456', '+447911123456'],
            ['12345', null],
            ['512345678', null],
        ];
    }

    public function testExigeConsentimientoYNombre(): void
    {
        [, $errores] = $this->app()->leads()->validarPaso2($this->paso2(['acepto' => '', 'nombre' => 'A']));
        $this->assertArrayHasKey('acepto', $errores);
        $this->assertArrayHasKey('nombre', $errores);
    }

    public function testHayQueExplicarQueSeNecesita(): void
    {
        $leads = $this->app()->leads();
        $error = fn (string $m) => $leads->validarPaso2($this->paso2(['mensaje' => $m]))[1]['mensaje'] ?? null;
        $this->assertStringContainsString('con una frase corta basta', $error("  \n "));
        foreach (['Precio', 'hola, precio', 'aa aa aa aa', '... - !!'] as $corto) {
            $this->assertStringContainsString('al menos 3 palabras', $error($corto), $corto);
        }
        foreach (['Quiero una ósmosis', 'Fuente para 20 personas', "Pierde agua.\n¿Reparáis?"] as $bien) {
            $this->assertNull($error($bien), $bien);
        }
    }

    public function testLaMismaSolicitudNoSeGuardaDosVeces(): void
    {
        $leads = $this->app()->leads();
        $espera = ['modo' => 'espera', 'profesional' => null];
        [$datos] = $leads->validarPaso2($this->paso2());
        $this->assertNotNull($leads->crearUnaVez($datos, $espera, []));
        $this->assertNull($leads->crearUnaVez($datos, $espera, []), 'Doble clic');
        $this->assertNotNull($leads->crearUnaVez(['mensaje' => 'También una ósmosis'] + $datos, $espera, []), 'Cuenta algo distinto');
        $this->assertSame(2, $leads->contar([]));
    }

    public function testElNombreNoLlevaEnlaces(): void
    {
        $leads = $this->app()->leads();
        foreach (['Gana dinero en www.malo.example', 'https://malo.example', 'malo.com', 'ana@malo.example'] as $mal) {
            $this->assertArrayHasKey('nombre', $leads->validarPaso2($this->paso2(['nombre' => $mal]))[1], $mal);
        }
        foreach (['Ana Mª Pérez-Ruiz', 'J. García', 'Bar El Racó, S.L.', "Joan d'Or"] as $bien) {
            $this->assertArrayNotHasKey('nombre', $leads->validarPaso2($this->paso2(['nombre' => $bien]))[1], $bien);
        }
    }

    public function testSinEnlacesEnElMensajeNiEnElMunicipio(): void
    {
        $leads = $this->app()->leads();
        foreach (['Mira esto en https://malo.example', 'Gana dinero en www.malo.example', '<a href=x>pincha aquí</a>'] as $mal) {
            $this->assertStringContainsString('sin enlaces', $leads->validarPaso2($this->paso2(['mensaje' => $mal]))[1]['mensaje'] ?? '', $mal);
        }
        $this->assertSame([], $leads->validarPaso2($this->paso2(['mensaje' => 'Vi vuestra web aguasincal.es y quiero una ósmosis']))[1]);
        $this->assertSame('', $leads->validarPaso2($this->paso2(['municipio' => 'www.malo.example']))[0]['municipio']);
    }

    public function testElMesVaEnHoraEspanola(): void
    {
        $app = $this->app();
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2($this->paso2());
        $id = $leads->crear($datos, ['modo' => 'espera', 'profesional' => null], []);
        $app->db()->exec("UPDATE leads SET creado = '2026-06-30T22:30:00Z' WHERE id = $id"); // 1 de julio, 0:30
        $this->assertSame(1, $leads->resumenMes('2026-07')['espera']);
        $this->assertSame(0, $leads->resumenMes('2026-06')['espera']);
        $this->assertSame(1, $leads->contar(['mes' => '2026-07']));
        $this->assertSame(0, $leads->contar(['mes' => '2026-06']));
    }

    public function testElEmailEsObligatorio(): void
    {
        $leads = $this->app()->leads();
        $this->assertStringContainsString('Indica tu email', $leads->validarPaso2($this->paso2(['email' => ' ']))[1]['email']);
        $this->assertStringContainsString('Revisa el email', $leads->validarPaso2($this->paso2(['email' => 'ana@ejemplo']))[1]['email']);
        [$datos, $errores] = $leads->validarPaso2($this->paso2(['email' => 'Ana@Ejemplo.test ']));
        $this->assertSame([], $errores);
        $this->assertSame('ana@ejemplo.test', $datos['email']);
    }

    public function testLasComunidadesSeEnrutanComoServicioPropio(): void
    {
        $this->assertSame('comunidades', Leads::servicioEfectivo('descalcificadores', 'comunidad'));
        $this->assertSame('descalcificadores', Leads::servicioEfectivo('descalcificadores', 'empresa'));
    }

    public function testCrearLeadActivoYEnEspera(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app);
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2($this->paso2());
        $activo = $leads->crear($datos, ['modo' => 'activo', 'profesional' => ['id' => $pro]], ['consentimiento_version' => 'v-activo']);
        $espera = $leads->crear($datos, ['modo' => 'espera', 'profesional' => null], ['consentimiento_version' => 'v-espera']);

        $this->assertSame('nuevo', $leads->obtener($activo)['estado']);
        $this->assertSame($pro, (int) $leads->obtener($activo)['profesional_id']);
        $this->assertSame('espera', $leads->obtener($espera)['estado']);
        $this->assertNull($leads->obtener($espera)['profesional_id']);
        $this->assertStringContainsString('#' . $activo, $leads->obtener($espera)['notas'], 'Marca el posible duplicado');
    }

    public function testAnonimizaLeadsAntiguos(): void
    {
        $app = $this->app();
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2($this->paso2());
        $id = $leads->crear($datos, ['modo' => 'espera', 'profesional' => null], []);
        $this->assertSame(0, $leads->anonimizarAntiguos(time()));
        $this->assertSame(1, $leads->anonimizarAntiguos(strtotime('+13 months')));
        $lead = $leads->obtener($id);
        $this->assertSame('', $lead['telefono']);
        $this->assertSame('(anonimizado)', $lead['nombre']);
        $this->assertSame('08201', $lead['cp'], 'Se conservan los datos no personales');
    }

    public function testFiltrosYExportacion(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app);
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2($this->paso2());
        $id = $leads->crear($datos, ['modo' => 'activo', 'profesional' => ['id' => $pro]], []);
        $leads->marcarEnviado($id, $pro);
        $this->assertSame(1, $leads->contar(['estado' => 'enviado', 'provincia' => '08']));
        $this->assertSame(0, $leads->contar(['provincia' => '29']));
        $filas = $leads->exportar(gmdate('Y-m'), $pro);
        $this->assertCount(1, $filas);
        $this->assertEquals(20.0, $filas[0]['precio_lead']);
    }

    public function testFacturacionMensual(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app);
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2($this->paso2());
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $ids[] = $leads->crear($datos, ['modo' => 'activo', 'profesional' => ['id' => $pro]], []);
        }
        $fechar = fn (int $id, string $fecha) => $app->db()->prepare('UPDATE leads SET enviado = ? WHERE id = ?')->execute([$fecha, $id]);
        $leads->marcarEnviado($ids[0], $pro);
        $leads->marcarEnviado($ids[1], $pro);
        $leads->cambiarEstado($ids[2], 'enviado'); // pasado por WhatsApp y marcado a mano
        $this->assertNotNull($leads->obtener($ids[2])['enviado']);
        $fechar($ids[0], '2026-11-30T22:30:00Z'); // 23:30 del 30 de noviembre en España
        $fechar($ids[1], '2026-11-30T23:30:00Z'); // 0:30 del 1 de diciembre en España
        $fechar($ids[2], '2026-12-10T10:00:00Z');
        $this->assertSame([$ids[0]], array_column($leads->exportar('2026-11', $pro), 'id'));
        $this->assertSame([$ids[1], $ids[2]], array_column($leads->exportar('2026-12', $pro), 'id'), 'El que no se ha enviado no cuenta');

        // Subir el precio no toca lo ya enviado, y reenviarlo tampoco lo cambia de mes.
        $app->db()->exec('UPDATE profesionales SET precio_lead = 30');
        $leads->marcarEnviado($ids[0], $pro);
        $leads->cambiarEstado($ids[2], 'invalido', 'duplicado');
        $this->assertSame(['2026-12' => ['enviados' => 2, 'invalidos' => 1, 'importe' => 20.0], '2026-11' => ['enviados' => 1, 'invalidos' => 0, 'importe' => 20.0]], $leads->mesesFacturacion());

        $this->assertSame(1, $leads->confirmarMes('2026-12', $pro));
        $this->assertSame(['valido', 'invalido', 'enviado'], [$leads->obtener($ids[1])['estado'], $leads->obtener($ids[2])['estado'], $leads->obtener($ids[0])['estado']]);
        $leads->marcarEnviado($ids[1], $pro);
        $this->assertSame('valido', $leads->obtener($ids[1])['estado'], 'Reenviar uno confirmado no lo desconfirma');
    }

    public function testSinPrecioAlEnviarSeUsaElDeLaFicha(): void
    {
        $app = $this->app();
        $pro = $this->profesional($app, ['precio_lead' => 0.0]);
        $leads = $app->leads();
        [$datos] = $leads->validarPaso2($this->paso2());
        $leads->marcarEnviado($leads->crear($datos, ['modo' => 'activo', 'profesional' => ['id' => $pro]], []), $pro);
        $app->db()->exec('UPDATE profesionales SET precio_lead = 25');
        $this->assertEquals(25.0, array_values($leads->mesesFacturacion())[0]['importe']);
    }
}
