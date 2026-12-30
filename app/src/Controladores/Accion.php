<?php
declare(strict_types=1);

namespace AguaSinCal\Controladores;

use AguaSinCal\App;
use AguaSinCal\Http;
use AguaSinCal\Leads;
use AguaSinCal\Revision;

/**
 * /accion/?t=… — enlaces de un clic del email de aviso.
 * GET solo muestra una confirmación (los antivirus de correo abren enlaces solos);
 * la acción se ejecuta con el botón (POST).
 */
final class Accion
{
    private const ACCIONES = [
        'enviar_email' => 'Enviar el lead al profesional por email',
        'enviar_whatsapp' => 'Enviar el lead al profesional por WhatsApp',
        'invalido' => 'Marcar el lead como inválido',
        'avisar_empresa' => 'Avisar a la empresa de que tiene un cliente',
    ];
    private const ACCIONES_EMPRESA = [
        'publicar_empresa' => 'Publicar la ficha de la empresa',
        'descartar_empresa' => 'Descartar el alta de la empresa',
        'asignar_email' => 'Dar a este email la gestión de la ficha',
    ];

    public function __construct(private readonly App $app)
    {
    }

    public function manejar(): string
    {
        Http::cabeceras(panel: true);
        $token = (string) ($_POST['t'] ?? $_GET['t'] ?? '');
        $datos = $this->app->firma()->verificar($token, time());
        if ($datos !== null && isset(self::ACCIONES_EMPRESA[$datos['a'] ?? ''])) {
            return $this->empresa($token, $datos);
        }
        if ($datos === null || !isset(self::ACCIONES[$datos['a'] ?? ''])) {
            http_response_code(403);
            return $this->render(['error' => 'El enlace no es válido o ha caducado. Gestiona el lead desde el panel.']);
        }
        $lead = $this->app->leads()->obtener((int) $datos['l']);
        if ($lead === null || $lead['anonimizado'] !== null) {
            http_response_code(404);
            return $this->render(['error' => 'Este lead ya no existe.']);
        }
        $profesional = $lead['profesional_id'] ? $this->app->profesionales()->obtener((int) $lead['profesional_id']) : null;
        $vars = [
            'token' => $token,
            'accion' => $datos['a'],
            'accion_nombre' => self::ACCIONES[$datos['a']],
            'lead' => $lead,
            'profesional' => $profesional,
            'motivos' => Leads::MOTIVOS_INVALIDO,
        ];
        if ($datos['a'] === 'avisar_empresa') {
            return $this->avisarEmpresa($vars, $lead);
        }
        if (!Http::esPost()) {
            return $this->render($vars);
        }
        return $this->render($vars + $this->ejecutar($datos['a'], $lead, $profesional));
    }

    /** Aviso a una empresa que no ha confirmado su email. El titular escribe a qué correo se manda y ve el texto antes. */
    private function avisarEmpresa(array $vars, array $lead): string
    {
        $empresa = $lead['profesional_id'] ? $this->app->directorio()->porId((int) $lead['profesional_id']) : null;
        if ($empresa === null || $lead['espera_empresa'] !== 'esperando' || $lead['enviado'] || $empresa['verificada'] || $empresa['ficha'] !== 'publicada') {
            return $this->render($vars + ['error' => 'Ya no hace falta avisar a la empresa: la solicitud está resuelta o la ficha ha cambiado. Míralo en el panel.']);
        }
        $avisos = $this->app->notificaciones();
        $email = Http::esPost() ? trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : '') : (string) $empresa['email'];
        $vars += ['empresa_aviso' => $empresa, 'email_aviso' => $email, 'texto_aviso' => $avisos->textoAvisoEmpresa($lead, $empresa), 'error_email' => ''];
        if (!Http::esPost()) {
            return $this->render($vars);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->render(['error_email' => 'Escribe un correo válido.'] + $vars);
        }
        $directorio = $this->app->directorio();
        if (mb_strtolower($email) !== mb_strtolower((string) $empresa['email'])) {
            // Queda en la ficha sin confirmar: no recibe datos de clientes hasta que la empresa pulse el enlace.
            $directorio->asignarEmail((int) $empresa['id'], $email);
        }
        if (!$avisos->avisarEmpresaSinConfirmar($lead, $directorio->porId((int) $empresa['id']), time())) {
            return $this->render($vars + ['error' => 'No se ha podido enviar el correo. Vuelve a intentarlo más tarde.']);
        }
        $this->app->leads()->anotarAvisoEmpresa((int) $lead['id']);
        return $this->render($vars + ['hecho' => 'Aviso enviado a ' . $empresa['nombre_comercial'] . ' (' . $email . '). Si confirma su correo, recibirá la solicitud sola.']);
    }

    /** @return array{hecho?: string, error?: string, whatsapp_url?: string} */
    private function ejecutar(string $accion, array $lead, ?array $profesional): array
    {
        $leads = $this->app->leads();
        if ($accion === 'invalido') {
            $motivo = (string) ($_POST['motivo'] ?? 'otro');
            $leads->cambiarEstado((int) $lead['id'], 'invalido', $motivo);
            return ['hecho' => 'Lead #' . $lead['id'] . ' marcado como inválido.'];
        }
        if ($profesional === null || !$profesional['activo']) {
            return ['error' => 'Este lead no tiene un profesional activo asignado. Asígnalo desde el panel.'];
        }
        $notificaciones = $this->app->notificaciones();
        if ($accion === 'enviar_email') {
            if ($lead['enviado']) {
                return ['hecho' => 'Lead #' . $lead['id'] . ' ya estaba enviado a ' . $profesional['nombre_comercial'] . '. Para volver a enviarlo, entra en el panel.'];
            }
            if ($profesional['email'] === '' || !$notificaciones->enviarAProfesional($lead, $profesional)) {
                return ['error' => 'No se ha podido enviar el email al profesional. Revisa su email en el panel.'];
            }
            $leads->marcarEnviado((int) $lead['id'], (int) $profesional['id']);
            return ['hecho' => 'Lead #' . $lead['id'] . ' enviado a ' . $profesional['nombre_comercial'] . '.'];
        }
        // enviar_whatsapp
        if ($profesional['whatsapp'] === '') {
            return ['error' => 'El profesional no tiene WhatsApp configurado en el panel.'];
        }
        $leads->marcarEnviado((int) $lead['id'], (int) $profesional['id']);
        return [
            'hecho' => 'Lead #' . $lead['id'] . ' marcado como enviado. Pulsa el botón para abrir WhatsApp con el mensaje preparado.',
            'whatsapp_url' => 'https://wa.me/' . $profesional['whatsapp'] . '?text=' . rawurlencode($notificaciones->textoWhatsapp($lead)),
        ];
    }

    /** Acciones sobre fichas del directorio (enlaces del aviso de alta o de reclamación). */
    private function empresa(string $token, array $datos): string
    {
        $directorio = $this->app->directorio();
        $empresa = $directorio->porId((int) ($datos['e'] ?? 0));
        if ($empresa === null) {
            http_response_code(404);
            return $this->render(['error' => 'Esta empresa ya no existe.']);
        }
        $vars = ['token' => $token, 'accion' => $datos['a'], 'accion_nombre' => self::ACCIONES_EMPRESA[$datos['a']], 'empresa' => $empresa, 'email_nuevo' => $datos['m'] ?? ''];
        $revision = $datos['a'] !== 'asignar_email';
        if (!Http::esPost()) {
            header('Referrer-Policy: no-referrer'); // el enlace lleva el token y la página enlaza a la web de la empresa
            return $this->render($vars + ($revision ? [
                'senales' => Revision::senales($empresa, $directorio->parecidas($empresa)),
                'provincia_nombre' => $empresa['base'] ? $this->app->provincias()->nombre($empresa['base']['provincia']) : '',
                'servicios' => $this->app->servicios(),
                'panel' => $this->app->rutaPanel() . '?r=profesional&id=' . (int) $empresa['id'],
            ] : []));
        }
        // Los dos enlaces (publicar y descartar) abren la misma revisión, con los dos botones.
        $accion = $revision && in_array($_POST['decision'] ?? '', ['publicar_empresa', 'descartar_empresa'], true) ? $_POST['decision'] : $datos['a'];
        $id = (int) $empresa['id'];
        $avisos = $this->app->notificaciones();
        // Los enlaces de revisión solo sirven mientras el alta está pendiente (no reabren fichas ocultadas después).
        if ($revision && $empresa['ficha'] !== 'pendiente') {
            return $this->render($vars + ['error' => 'Esta ficha ya no está pendiente (ahora: ' . $empresa['ficha'] . '). Gestiónala desde el panel.']);
        }
        switch ($accion) {
            case 'publicar_empresa':
                $directorio->cambiarFicha($id, 'publicada');
                $avisos->avisarEmpresaPublicada($directorio->porId($id));
                return $this->render($vars + ['hecho' => 'Ficha publicada: ' . $this->app->url('/empresa/' . $empresa['slug'] . '/')]);
            case 'descartar_empresa':
                $directorio->cambiarFicha($id, 'oculta');
                return $this->render($vars + ['hecho' => 'Alta descartada. La ficha queda oculta (puedes recuperarla desde el panel).']);
            default: // asignar_email
                if (!filter_var($datos['m'] ?? '', FILTER_VALIDATE_EMAIL)) {
                    return $this->render($vars + ['error' => 'El email no es válido.']);
                }
                $directorio->asignarEmail($id, (string) $datos['m']);
                $avisos->enlaceEdicionEmpresa($directorio->porId($id), time(), false);
                return $this->render($vars + ['hecho' => 'Email asignado. Le hemos enviado el enlace para editar la ficha.']);
        }
    }

    private function render(array $vars): string
    {
        return $this->app->twig()->render('pages/accion.twig', $vars + [
            'pagina' => ['titulo' => isset($vars['empresa']) ? 'Revisar ficha' : 'Gestionar lead', 'seo_title' => (isset($vars['empresa']) ? 'Revisar ficha' : 'Gestionar lead') . ' | AguaSinCal', 'descripcion' => '', 'ruta' => '/accion/', 'indexable' => false],
        ]);
    }
}
