<?php
declare(strict_types=1);

namespace AguaSinCal;

/**
 * Correos de una solicitud recién llegada: a la empresa (si se envía sola), al titular y al cliente.
 * Se mandan después de contestar al navegador. Si el servidor de correo falla, la solicitud ya está guardada
 * y se vuelve a intentar sola, para que ninguna se quede sin que nadie se entere.
 */
final class Entregas
{
    /** Minutos que se dejan antes de reintentar: el primer envío puede seguir en marcha. */
    public const ESPERA = 600;
    public const DIAS_REINTENTO = 3;
    /** Confirmaciones al mismo email en 24 horas: que nadie use el formulario para llenarle el buzón a otro. */
    public const MAX_CONFIRMACIONES = 3;

    public function __construct(private readonly App $app)
    {
    }

    /** $elegida: el cliente eligió a la empresa en el directorio. Nunca lanza excepciones. */
    public function procesar(int $id, bool $elegida, int $ahora): bool
    {
        try {
            $leads = $this->app->leads();
            $avisos = $this->app->notificaciones();
            $lead = $leads->obtener($id);
            if ($lead === null || $lead['avisado'] !== null || $lead['anonimizado'] !== null) {
                return false;
            }
            $empresa = $lead['profesional_id'] ? $this->app->directorio()->porId((int) $lead['profesional_id']) : null;
            if (!$lead['enviado'] && $lead['espera_empresa'] === '' && $avisos->enviarAlLlegar($lead, $empresa, $elegida)) {
                $leads->marcarEnviado($id, (int) $empresa['id']);
                $lead = $leads->obtener($id);
            }
            if (!$avisos->avisarTitular($lead, $ahora)) {
                error_log('[leads] No ha salido el aviso de la solicitud #' . $id . '; se reintentará.');
                return false;
            }
            // Antes de escribir al cliente: si eso falla, no se repite lo que ya ha salido.
            $leads->marcarAvisado($id);
            $clave = 'confirmacion:' . hash('sha256', $lead['email']);
            if (!$this->app->limitador()->superado($clave, self::MAX_CONFIRMACIONES, 86400, $ahora)) {
                $this->app->limitador()->registrar($clave, $ahora);
                $avisos->confirmarCliente($lead, $empresa);
            }
            return true;
        } catch (\Throwable $e) {
            error_log('[leads] Error al avisar de la solicitud #' . $id . ': ' . $e->getMessage());
            return false;
        }
    }

    /** Solicitudes cuyo aviso no salió. Si la empresa no la recibe sola, el titular la envía desde su aviso. */
    public function reintentar(int $ahora): int
    {
        $n = 0;
        foreach ($this->app->leads()->sinAvisar($ahora - self::DIAS_REINTENTO * 86400, $ahora - self::ESPERA) as $id) {
            $n += $this->procesar($id, false, $ahora) ? 1 : 0;
        }
        return $n;
    }
}
