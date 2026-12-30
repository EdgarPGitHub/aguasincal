<?php
declare(strict_types=1);

namespace AguaSinCal;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Envío de emails en texto plano.
 * - transporte "smtp": usa el buzón del hosting (recomendado: avisos@aguasincal.es).
 * - transporte "archivo": guarda cada email como .eml en $dirArchivo (desarrollo y tests).
 */
final class Correo
{
    public function __construct(private readonly array $conf, private readonly string $dirArchivo)
    {
    }

    /**
     * @param string|list<string> $para uno o varios destinatarios, a la vista de todos
     * @param ?string $copiaOculta recibe el mismo correo sin que los demás lo vean
     * @return bool si lo ha aceptado el servidor para al menos un destinatario (la copia no cuenta)
     */
    public function enviar(string|array $para, string $asunto, string $texto, ?string $responderA = null, ?string $copiaOculta = null): bool
    {
        $para = array_values(array_filter((array) $para, fn ($e) => (bool) filter_var($e, FILTER_VALIDATE_EMAIL)));
        if (!$para) {
            return false;
        }
        $copiaOculta = filter_var((string) $copiaOculta, FILTER_VALIDATE_EMAIL) && !in_array($copiaOculta, $para, true) ? $copiaOculta : null;
        if (($this->conf['transporte'] ?? 'archivo') !== 'smtp') {
            return $this->guardarEnArchivo(implode(', ', $para), $asunto, $texto, $responderA, $copiaOculta);
        }

        $mail = new PHPMailer(true);
        // PHPMailer da error si falla un solo destinatario, aunque a los demás ya les haya llegado: se apunta quién lo recibe.
        $aceptados = [];
        $mail->action_function = function ($ok, $a) use (&$aceptados): void {
            if ($ok) {
                $aceptados[] = is_array($a[0] ?? null) ? $a[0][0] : ($a[0] ?? '');
            }
        };
        try {
            $mail->isSMTP();
            // Por defecto espera 5 minutos si el servidor de correo no contesta.
            $mail->Timeout = 15;
            $mail->getSMTPInstance()->Timelimit = 30;
            $mail->Host = (string) $this->conf['host'];
            $mail->Port = (int) ($this->conf['puerto'] ?? 465);
            $mail->SMTPAuth = true;
            $mail->Username = (string) $this->conf['usuario'];
            $mail->Password = (string) $this->conf['clave'];
            $mail->SMTPSecure = ($this->conf['seguridad'] ?? 'ssl') === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->setFrom((string) ($this->conf['remitente'] ?? $this->conf['usuario']), (string) ($this->conf['remitente_nombre'] ?? 'AguaSinCal'));
            foreach ($para as $destino) {
                $mail->addAddress($destino);
            }
            if ($copiaOculta !== null) {
                $mail->addBCC($copiaOculta);
            }
            if ($responderA !== null && filter_var($responderA, FILTER_VALIDATE_EMAIL)) {
                $mail->addReplyTo($responderA);
            }
            $mail->Subject = $asunto;
            $mail->Body = $texto;
            $mail->isHTML(false);
            return $mail->send();
        } catch (\Throwable $e) {
            error_log('[correo] Error enviando a ' . implode(', ', $para) . ': ' . $e->getMessage());
            return array_intersect($para, $aceptados) !== [];
        }
    }

    private function guardarEnArchivo(string $para, string $asunto, string $texto, ?string $responderA, ?string $copiaOculta): bool
    {
        if (!is_dir($this->dirArchivo)) {
            mkdir($this->dirArchivo, 0750, true);
        }
        $cabeceras = "To: $para\r\nSubject: $asunto\r\n" . ($copiaOculta ? "Bcc: $copiaOculta\r\n" : '') . ($responderA ? "Reply-To: $responderA\r\n" : '') . "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
        $nombre = sprintf('%s/%s-%s.eml', $this->dirArchivo, gmdate('Ymd-His'), bin2hex(random_bytes(4)));
        return file_put_contents($nombre, $cabeceras . $texto) !== false;
    }
}
