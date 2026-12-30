<?php
declare(strict_types=1);

namespace AguaSinCal\Tests;

use AguaSinCal\App;
use AguaSinCal\Mantenimiento;
use PHPUnit\Framework\TestCase;

final class MantenimientoTest extends TestCase
{
    private string $datos;

    protected function setUp(): void
    {
        $this->datos = sys_get_temp_dir() . '/aguasincal-mant-' . bin2hex(random_bytes(4));
        mkdir($this->datos);
    }

    private function app(): App
    {
        return new App(dirname(__DIR__), $this->datos, ['entorno' => 'desarrollo']);
    }

    public function testSeEjecutaUnaVezCada24Horas(): void
    {
        $ahora = 1_800_000_000;
        $mantenimiento = new Mantenimiento($this->app());
        $r = $mantenimiento->siToca($ahora);
        $this->assertNotNull($r);
        $this->assertFileExists($this->datos . '/backups/' . $r['copia']);
        $this->assertNull($mantenimiento->siToca($ahora + 3600), 'No repite antes de 24 h');
        $this->assertNotNull($mantenimiento->siToca($ahora + 86400 + 1), 'Vuelve a ejecutarse al día siguiente');
    }

    public function testAvisaUnaVezDeLosErroresNuevos(): void
    {
        $app = new App(dirname(__DIR__), $this->datos, ['entorno' => 'desarrollo', 'leads_email' => 'titular@ejemplo.test', 'correo' => ['transporte' => 'archivo']]);
        $m = new Mantenimiento($app);
        $this->assertSame(0, $m->avisarErrores(), 'Sin registro no hay nada que avisar');
        mkdir($this->datos . '/logs');
        $registro = $this->datos . '/logs/php-error.log';
        file_put_contents($registro, "[1] [correo] Error antiguo\n");
        $this->assertSame(0, $m->avisarErrores(), 'Lo anterior a la primera revisión no cuenta');
        file_put_contents($registro, "[2] [correo] Error nuevo\n[3] PHP Warning: nada grave\n", FILE_APPEND);
        $this->assertSame(1, $m->avisarErrores());
        $this->assertSame(0, $m->avisarErrores(), 'No repite los mismos');
        $correos = glob($this->datos . '/correo/*.eml') ?: [];
        $this->assertCount(1, $correos);
        $texto = (string) file_get_contents($correos[0]);
        $this->assertStringContainsString('Error nuevo', $texto);
        $this->assertStringNotContainsString('Error antiguo', $texto);
    }

    public function testSiFallaUnaTareaLasDemasSeHacen(): void
    {
        file_put_contents($this->datos . '/backups', 'no es una carpeta');
        $antes = ini_set('error_log', $this->datos . '/errores.txt');
        $r = @(new Mantenimiento($this->app()))->ejecutar(time());
        ini_set('error_log', (string) $antes);
        $this->assertSame('', $r['copia']);
        $this->assertSame(0, $r['anonimizados']);
        $this->assertStringContainsString('[mantenimiento] copia', (string) file_get_contents($this->datos . '/errores.txt'));
    }

    public function testBorraCopiasDeMasDe14Dias(): void
    {
        mkdir($this->datos . '/backups');
        $vieja = $this->datos . '/backups/aguasincal-2000-01-01.sqlite';
        touch($vieja);
        (new Mantenimiento($this->app()))->ejecutar(time());
        $this->assertFileDoesNotExist($vieja);
    }
}
