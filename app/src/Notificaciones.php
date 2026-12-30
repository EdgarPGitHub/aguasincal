<?php
declare(strict_types=1);

namespace AguaSinCal;

/** Emails que genera un lead: aviso al titular, envío al profesional y confirmación al cliente. */
final class Notificaciones
{
    public const CADUCIDAD_ENLACES = 30 * 86400;

    public function __construct(private readonly App $app, private readonly Correo $correo)
    {
    }

    /** Aviso al titular con enlaces de acción firmados. */
    public function avisarTitular(array $lead, int $ahora, bool $freno = false): bool
    {
        $para = (string) $this->app->local('leads_email', '');
        if ($para === '') {
            error_log('[leads] Falta leads_email en config.local.php; el lead #' . $lead['id'] . ' solo está en el panel.');
            return false;
        }
        $enlaces = [];
        $caduca = $ahora + self::CADUCIDAD_ENLACES;
        $esperando = ($lead['espera_empresa'] ?? '') === 'esperando';
        if ($esperando) {
            $enlaces['avisar_empresa'] = $this->enlaceAccion('avisar_empresa', (int) $lead['id'], $caduca);
        } elseif ($lead['modo'] === 'activo' && !empty($lead['profesional_id']) && !$lead['enviado']) {
            $enlaces['enviar_email'] = $this->enlaceAccion('enviar_email', (int) $lead['id'], $caduca);
            $enlaces['enviar_whatsapp'] = $this->enlaceAccion('enviar_whatsapp', (int) $lead['id'], $caduca);
        }
        $enlaces['invalido'] = $this->enlaceAccion('invalido', (int) $lead['id'], $caduca);
        $enlaces['panel'] = $this->app->url($this->app->rutaPanel() . '?r=lead&id=' . (int) $lead['id']);

        $asunto = sprintf(
            '[AguaSinCal] Lead #%d · %s · %s (%s) · %s',
            $lead['id'],
            $this->app->servicios()[$lead['servicio']]['formulario'] ?? $lead['servicio'],
            $lead['municipio'] !== '' ? $lead['municipio'] : $lead['cp'],
            $this->app->provincias()->nombre($lead['provincia']),
            $esperando ? 'AVISAR A LA EMPRESA' : ($lead['modo'] !== 'activo' ? 'LISTA DE ESPERA' : ($lead['enviado'] ? 'ENVIADO' : 'ACTIVO')),
        );
        // Destacada de la zona del cliente (a qué web o empresa propia le toca), si el municipio se reconoce.
        $zona = $lead['municipio'] !== ''
            ? $this->app->directorio()->destacadaDeZona($lead['municipio'], $lead['provincia'], date('Y-m-d', $ahora),
                Leads::servicioEfectivo($lead['servicio'], $lead['tipo_cliente']))
            : null;
        $texto = $this->app->twig()->render('correo/titular.txt.twig', ['lead' => $lead, 'enlaces' => $enlaces, 'zona' => $zona, 'freno' => $freno] + $this->comun());
        return $this->correo->enviar($para, $asunto, $texto);
    }

    /**
     * Al llegar una solicitud, se envía sola si la empresa tiene activado el envío automático o si el cliente la ha
     * elegido en el directorio y ella confirmó su email. En los demás casos, el titular la envía desde su aviso.
     */
    public function enviarAlLlegar(array $lead, ?array $profesional, bool $elegida): bool
    {
        if ($lead['modo'] !== 'activo' || $profesional === null || !$profesional['activo']
            || !($profesional['envio_automatico'] || ($elegida && $profesional['verificada']))) {
            return false;
        }
        return $this->enviarAProfesional($lead, $profesional);
    }

    /**
     * Envío del lead al profesional, a todos sus emails, con copia oculta al buzón de leads del titular.
     * Al pulsar «Responder», escribe directamente al cliente; si no dejó email, al buzón de leads.
     */
    public function enviarAProfesional(array $lead, array $profesional): bool
    {
        $asunto = sprintf(
            'Cliente de AguaSinCal.es nº %d: %s en %s (%s)',
            $lead['id'],
            mb_strtolower($this->app->servicios()[$lead['servicio']]['formulario'] ?? $lead['servicio']),
            $lead['municipio'] !== '' ? $lead['municipio'] : $this->app->provincias()->nombre($lead['provincia']),
            $lead['cp'],
        );
        $buzon = (string) ($this->app->local('leads_copia', '') ?: $this->app->local('leads_email', ''));
        $texto = $this->app->twig()->render('correo/profesional.txt.twig', ['lead' => $lead, 'profesional' => $profesional, 'buzon' => $buzon] + $this->comun());
        return $this->correo->enviar(Profesionales::emails($profesional), $asunto, $texto, $lead['email'] ?: $buzon, $buzon);
    }

    /** Confirmación al cliente, solo si dejó email. */
    public function confirmarCliente(array $lead, ?array $profesional): bool
    {
        if ($lead['email'] === '') {
            return false;
        }
        $texto = $this->app->twig()->render('correo/cliente.txt.twig', ['lead' => $lead, 'profesional' => $profesional] + $this->comun());
        return $this->correo->enviar($lead['email'], 'Hemos recibido tu solicitud – AguaSinCal', $texto, (string) ($this->app->config('site')['email_publico'] ?: null));
    }

    /** Al cliente: la empresa que eligió no ha confirmado su ficha y no aceptó otra. Solo si dejó email. */
    public function empresaNoConfirmo(array $lead, ?array $empresa): bool
    {
        if ($lead['email'] === '' || $empresa === null) {
            return false;
        }
        $otras = $empresa['base'] ? '/empresas/' . $this->app->provincias()->slug($empresa['base']['provincia']) . '/' . $empresa['base']['slug'] . '/' : '/empresas/';
        $texto = $this->app->twig()->render('correo/cliente-sin-respuesta.txt.twig', ['lead' => $lead, 'empresa' => $empresa, 'otras' => $this->app->url($otras)] + $this->comun());
        return $this->correo->enviar($lead['email'], 'Tu solicitud a ' . $empresa['nombre_comercial'] . ' – AguaSinCal', $texto, (string) ($this->app->config('site')['email_publico'] ?: null));
    }

    /**
     * Aviso a una empresa sin confirmar: hay un cliente interesado. Lleva el servicio y la zona, nunca sus datos.
     * Lo manda el titular, uno a uno, desde el enlace del lead.
     */
    public function avisarEmpresaSinConfirmar(array $lead, array $empresa, int $ahora): bool
    {
        $asunto = 'Un cliente quiere pedir presupuesto a ' . $empresa['nombre_comercial'];
        return $this->correo->enviar((string) $empresa['email'], $asunto, $this->textoAvisoEmpresa($lead, $empresa, $ahora), (string) ($this->app->config('site')['email_publico'] ?: null));
    }

    /** Texto de ese aviso. Sin $ahora es la muestra que ve el titular: no lleva un enlace que funcione. */
    public function textoAvisoEmpresa(array $lead, array $empresa, ?int $ahora = null): string
    {
        $token = $ahora === null ? null : $this->app->firma()->firmar(
            ['a' => 'editar_empresa', 'e' => (int) $empresa['id'], 'h' => Directorio::huellaEmail((string) $empresa['email'])],
            $ahora + \AguaSinCal\Controladores\Empresas::CADUCIDAD_ENLACE_EDICION,
        );
        return $this->app->twig()->render('correo/empresa-aviso.txt.twig', [
            'lead' => $lead,
            'empresa' => $empresa,
            'enlace' => $token === null ? '[enlace para confirmar su correo]' : $this->app->url('/empresas/editar/?t=' . $token),
            'acceso' => $this->app->url('/empresas/acceso/?empresa=' . $empresa['slug']),
            'ficha' => $this->app->url('/empresa/' . $empresa['slug'] . '/'),
        ] + $this->comun());
    }

    /** Texto para reenviar el lead por WhatsApp al profesional. */
    public function textoWhatsapp(array $lead): string
    {
        return trim($this->app->twig()->render('correo/whatsapp.txt.twig', ['lead' => $lead] + $this->comun()));
    }

    /** Enlace para editar la ficha (al darse de alta o cuando la empresa lo pide). Abrirlo verifica el email. */
    public function enlaceEdicionEmpresa(array $empresa, int $ahora, bool $alta): bool
    {
        if (!filter_var($empresa['email'], FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $token = $this->app->firma()->firmar(
            ['a' => 'editar_empresa', 'e' => (int) $empresa['id'], 'h' => Directorio::huellaEmail((string) $empresa['email'])],
            $ahora + \AguaSinCal\Controladores\Empresas::CADUCIDAD_ENLACE_EDICION,
        );
        return $this->enviarEnlaceEmpresa($empresa, $token, $alta ? 'alta' : 'edicion');
    }

    /**
     * Enlace para quien reclama la ficha con un correo del dominio de su web. La ficha no cambia todavía:
     * el email se asigna cuando lo confirma desde ese buzón.
     */
    public function enlaceReclamacionEmpresa(array $empresa, string $email, int $ahora): bool
    {
        $token = $this->app->firma()->firmar(
            ['a' => 'reclamar_empresa', 'e' => (int) $empresa['id'], 'm' => $email],
            $ahora + \AguaSinCal\Controladores\Empresas::CADUCIDAD_ENLACE_EDICION,
        );
        return $this->enviarEnlaceEmpresa(['email' => $email] + $empresa, $token, 'reclamacion');
    }

    private function enviarEnlaceEmpresa(array $empresa, string $token, string $tipo): bool
    {
        $texto = $this->app->twig()->render('correo/empresa-enlace.txt.twig', [
            'empresa' => $empresa,
            'tipo' => $tipo,
            'enlace' => $this->app->url('/empresas/editar/?t=' . $token),
        ] + $this->comun());
        $asunto = $tipo === 'alta' ? 'Confirma tu email y revisa tu ficha en AguaSinCal' : ($tipo === 'reclamacion' ? 'Confirma que la ficha es tuya en AguaSinCal' : 'Enlace para editar tu ficha en AguaSinCal');
        return $this->correo->enviar((string) $empresa['email'], $asunto, $texto);
    }

    public function avisarEmpresaPublicada(array $empresa): bool
    {
        if (!filter_var($empresa['email'], FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $texto = $this->app->twig()->render('correo/empresa-publicada.txt.twig', [
            'empresa' => $empresa,
            'ficha' => $this->app->url('/empresa/' . $empresa['slug'] . '/'),
            'acceso' => $this->app->url('/empresas/acceso/'),
        ] + $this->comun());
        return $this->correo->enviar((string) $empresa['email'], 'Tu ficha ya está publicada en AguaSinCal', $texto, (string) ($this->app->config('site')['email_publico'] ?: null));
    }

    /** Aviso al titular sobre una ficha: alta nueva, reclamación de una ficha, email confirmado o cambios hechos por la empresa. */
    public function avisarTitularEmpresa(array $empresa, string $tipo, int $ahora, array $extra = []): bool
    {
        $para = (string) $this->app->local('leads_email', '');
        if ($para === '') {
            return false;
        }
        $caduca = $ahora + self::CADUCIDAD_ENLACES;
        $firmar = fn (array $datos) => $this->app->url('/accion/?t=' . $this->app->firma()->firmar($datos + ['e' => (int) $empresa['id']], $caduca));
        $enlaces = ['panel' => $this->app->url($this->app->rutaPanel() . '?r=profesional&id=' . (int) $empresa['id'])];
        if ($tipo === 'alta' || (in_array($tipo, ['cambios', 'confirmada'], true) && $empresa['ficha'] === 'pendiente')) {
            $enlaces['publicar'] = $firmar(['a' => 'publicar_empresa']);
        } elseif ($tipo === 'reclamacion') {
            $enlaces['asignar'] = $firmar(['a' => 'asignar_email', 'm' => (string) $extra['email']]);
        }
        $asuntos = ['alta' => 'Nueva empresa para revisar', 'reclamacion' => 'Reclamación de ficha', 'cambios' => 'Ficha actualizada por la empresa', 'confirmada' => 'Email confirmado'];
        $texto = $this->app->twig()->render('correo/titular-empresa.txt.twig', [
            'empresa' => $empresa, 'tipo' => $tipo, 'extra' => $extra, 'enlaces' => $enlaces,
            'ficha' => $this->app->url('/empresa/' . $empresa['slug'] . '/'),
            'senales' => Revision::senales($empresa, $this->app->directorio()->parecidas($empresa)),
        ] + $this->comun());
        return $this->correo->enviar($para, '[AguaSinCal] ' . ($asuntos[$tipo] ?? 'Empresa') . ': ' . $empresa['nombre_comercial'], $texto);
    }

    public function enlaceAccion(string $accion, int $leadId, int $caduca): string
    {
        $token = $this->app->firma()->firmar(['a' => $accion, 'l' => $leadId], $caduca);
        return $this->app->url('/accion/?t=' . $token);
    }

    private function comun(): array
    {
        return [
            'servicios' => $this->app->servicios(),
            'provincias' => $this->app->provincias()->todas(),
            'tipos_cliente' => Leads::TIPOS_CLIENTE,
            'modalidades' => Leads::MODALIDADES,
            'site' => $this->app->config('site'),
        ];
    }
}
