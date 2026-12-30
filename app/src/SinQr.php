<?php
declare(strict_types=1);

namespace AguaSinCal;

use RobThree\Auth\Providers\Qr\IQRCodeProvider;

/**
 * El panel no dibuja códigos QR: la clave se escribe a mano o se abre con un enlace, y así el servidor
 * no necesita una librería de QR. La de verificación en dos pasos exige un proveedor aunque no se use.
 */
final class SinQr implements IQRCodeProvider
{
    public function getQRCodeImage(string $qrText, int $size): string
    {
        throw new \LogicException('El panel no usa códigos QR');
    }

    public function getMimeType(): string
    {
        return '';
    }
}
