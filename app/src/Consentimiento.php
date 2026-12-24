<?php
declare(strict_types=1);

namespace AguaSinCal;

/**
 * Textos de consentimiento del formulario. Cada lead guarda la versión aceptada.
 * Si cambias un texto, sube VERSION para poder demostrar qué aceptó cada persona.
 */
final class Consentimiento
{
    public const VERSION = '2026-10-v1';

    /**
     * Versión del texto aceptado. Con profesional, incluye su id: si cambia quién recibirá los datos entre
     * que se muestra el texto y se envía el formulario, la versión ya no coincide y se vuelve a pedir.
     */
    public static function version(string $modo, ?array $profesional = null): string
    {
        return self::VERSION . '-' . $modo . (in_array($modo, ['activo', 'aviso'], true) && isset($profesional['id']) ? '-p' . (int) $profesional['id'] : '');
    }

    /**
     * Modos: 'activo' (hay empresa), 'aviso' (la empresa elegida aún no ha confirmado su email: recibe los datos solo
     * si lo hace) y 'espera' (no hay nadie).
     */
    public static function texto(string $modo, ?array $profesional, string $nombreSitio): string
    {
        if (in_array($modo, ['activo', 'aviso'], true) && $profesional !== null) {
            $empresa = trim((string) ($profesional['razon_social'] ?? '')) ?: (string) $profesional['nombre_comercial'];
            $comercial = (string) $profesional['nombre_comercial'];
            $quien = $empresa === $comercial ? $comercial : $comercial . ' (' . $empresa . ')';
            if ($modo === 'aviso') {
                return sprintf(
                    'He leído la política de privacidad y acepto que %s trate mis datos para gestionar mi solicitud y que los comunique a %s solo si confirma su correo.',
                    $nombreSitio,
                    $quien,
                );
            }
            return sprintf(
                'He leído la política de privacidad y acepto que %s trate mis datos para gestionar mi solicitud y que los comunique a %s, el profesional que me preparará el presupuesto.',
                $nombreSitio,
                $quien,
            );
        }
        return sprintf(
            'He leído la política de privacidad y acepto que %s guarde mis datos para avisarme cuando haya un profesional verificado en mi zona. No se comunicarán a ninguna empresa sin volver a pedirme permiso.',
            $nombreSitio,
        );
    }

    /** Casilla opcional: qué hacer si la empresa elegida no confirma a tiempo. */
    public static function textoRespaldo(array $empresa, array $respaldo): string
    {
        return sprintf(
            'Si %s no confirma en %d días laborables, acepto que paséis mi solicitud a %s para que me prepare el presupuesto.',
            $empresa['nombre_comercial'],
            Esperas::DIAS_LABORABLES,
            $respaldo['nombre_comercial'],
        );
    }
}
