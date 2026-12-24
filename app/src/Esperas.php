<?php
declare(strict_types=1);

namespace AguaSinCal;

/**
 * Solicitudes que esperan a que la empresa elegida confirme su email.
 *  - Si confirma, le llegan en ese momento.
 *  - Si pasan DIAS_LABORABLES sin confirmar, van a la otra empresa que el cliente aceptó al pedirlo; si no aceptó
 *    ninguna, se le avisa (si dejó email) y no se comunican a nadie más.
 */
final class Esperas
{
    public const DIAS_LABORABLES = 2;
    /** Una empresa que confirma más tarde ya no recibe solicitudes de hace más de estos días. */
    public const DIAS_MAXIMOS = 30;

    public function __construct(private readonly App $app)
    {
    }

    /** La empresa acaba de confirmar su email: se le pasan las solicitudes que la esperaban. */
    public function entregar(int $empresaId, int $ahora): int
    {
        $empresa = $this->app->directorio()->porId($empresaId);
        if ($empresa === null || !$empresa['verificada'] || !$empresa['activo']) {
            return 0;
        }
        $leads = $this->app->leads();
        $avisos = $this->app->notificaciones();
        $n = 0;
        foreach ($leads->esperandoEmpresa($empresaId, gmdate('Y-m-d\TH:i:s\Z', $ahora - self::DIAS_MAXIMOS * 86400)) as $lead) {
            if (!$avisos->enviarAProfesional($lead, $empresa)) {
                continue;
            }
            $leads->terminarEspera((int) $lead['id']);
            $leads->marcarEnviado((int) $lead['id'], $empresaId);
            $avisos->avisarTitular($leads->obtener((int) $lead['id']), $ahora);
            $n++;
        }
        return $n;
    }

    /** Tarea diaria: resuelve las que ya han esperado bastante. */
    public function revisar(int $ahora): int
    {
        $leads = $this->app->leads();
        $avisos = $this->app->notificaciones();
        $n = 0;
        foreach ($leads->esperandoEmpresa() as $lead) {
            if ($lead['espera_empresa'] !== 'esperando' || self::vence((string) $lead['creado']) > $ahora) {
                continue;
            }
            $id = (int) $lead['id'];
            $respaldo = $lead['respaldo_id'] ? $this->app->directorio()->porId((int) $lead['respaldo_id']) : null;
            if ($respaldo !== null && $respaldo['activo']) {
                $leads->pasarARespaldo($id);
                $lead = $leads->obtener($id);
                if ($avisos->enviarAlLlegar($lead, $respaldo, true)) {
                    $leads->marcarEnviado($id, (int) $respaldo['id']);
                }
                $avisos->avisarTitular($leads->obtener($id), $ahora);
                $avisos->confirmarCliente($leads->obtener($id), $respaldo);
            } else {
                $leads->terminarEspera($id, 'vencida');
                $avisos->empresaNoConfirmo($lead, $this->app->directorio()->porId((int) $lead['profesional_id']));
            }
            $n++;
        }
        return $n;
    }

    /** Momento en que se cumplen los días laborables (de lunes a viernes) desde que se recibió. */
    public static function vence(string $creado): int
    {
        $fecha = new \DateTimeImmutable($creado);
        for ($dias = 0; $dias < self::DIAS_LABORABLES;) {
            $fecha = $fecha->modify('+1 day');
            $dias += (int) $fecha->format('N') < 6 ? 1 : 0;
        }
        return $fecha->getTimestamp();
    }
}
