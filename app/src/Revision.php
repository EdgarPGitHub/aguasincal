<?php
declare(strict_types=1);

namespace AguaSinCal;

/**
 * Señales automáticas para decidir si se publica una ficha del directorio. Solo ayudan: decide el titular.
 * No se visita la web de la empresa desde el servidor (la dirección la escribe cualquiera en el formulario).
 */
final class Revision
{
    private const CORREO_GRATUITO = '/^(gmail|googlemail|hotmail|outlook|live|msn|yahoo|ymail|icloud|me|aol|gmx|proton|protonmail|telefonica|movistar|terra)\./';
    /** Webs que son un perfil en un sitio de otros: tener un correo de ese dominio no demuestra nada. */
    private const SITIO_COMPARTIDO = '/(^|\.)(facebook|instagram|linkedin|twitter|x|tiktok|youtube|google|goo|wixsite|wordpress|blogspot|business|jimdofree|webnode|paginasamarillas|milanuncios|habitissimo)\.[a-z.]+$/';
    private const SPAM = 'casinos?|apuestas|viagra|cialis|bitcoin|cripto\w*|crypto\w*|forex|trading|pr[eé]stamos?|porno?|escorts?|sexo|tarot|backlinks?|posicionamiento web';
    private const DEL_SECTOR = '/agua|aigua|water|descalcif|[oó]smosis|filtr|dispensador|fontaner|antical/iu';

    /**
     * @param array $e ficha completa (Directorio::porId)
     * @param array<int, array> $otras fichas parecidas (Directorio::parecidas)
     * @return array<int, array{ok: bool, texto: string}> primero lo que hay que mirar
     */
    public static function senales(array $e, array $otras): array
    {
        $s = [];
        $s[] = $e['verificada']
            ? [true, 'Email confirmado: alguien con acceso a ese buzón pulsó el botón.']
            : [false, 'Email sin confirmar todavía.'];
        $s[] = self::dominio((string) $e['email'], (string) $e['web']);
        if ($e['telefono'] === '') {
            $s[] = [false, 'No ha puesto teléfono.'];
        }

        $descripcion = trim((string) $e['descripcion']);
        $texto = $e['nombre_comercial'] . "\n" . $e['razon_social'] . "\n" . $descripcion;
        $problemas = [];
        if (preg_match_all('/\b(?:' . self::SPAM . ')\b/iu', $texto, $m)) {
            $problemas[] = 'Palabras típicas de spam: ' . implode(', ', array_unique(array_map('mb_strtolower', $m[0]))) . '.';
        }
        if (preg_match('#https?:|www\.|@|\b[a-z0-9-]+\.(?:com|es|cat|net|org|info|eu|io|ru|cn|shop|online|site|xyz|top)\b#iu', $texto)) {
            $problemas[] = 'Hay una web o un email dentro del texto.';
        }
        if (preg_match('/(?:\d[ .\-]?){9,}/', $texto)) {
            $problemas[] = 'Hay un teléfono dentro del texto.';
        }
        if (preg_match('/[^\P{L}\p{Latin}]/u', $texto)) {
            $problemas[] = 'Hay letras de otro alfabeto (cirílico, chino…).';
        }
        $letras = preg_match_all('/\p{L}/u', $descripcion);
        if ($letras >= 30 && preg_match_all('/\p{Lu}/u', $descripcion) > $letras * 0.4) {
            $problemas[] = 'La descripción está casi toda en mayúsculas.';
        }
        foreach ($problemas as $p) {
            $s[] = [false, $p];
        }
        if (!$problemas) {
            $s[] = [true, 'Texto sin enlaces, teléfonos ni palabras típicas de spam.'];
        }
        if ($descripcion === '') {
            $s[] = [false, 'No ha escrito descripción.'];
        } elseif (!preg_match(self::DEL_SECTOR, $texto)) {
            $s[] = [false, 'El texto no menciona nada de tratamiento de agua.'];
        }
        foreach ($otras as $o) {
            $s[] = [false, sprintf('Coincide en %s con otra ficha: %s (%s).', implode(' y ', $o['coincide']), $o['nombre_comercial'], $o['ficha'])];
        }
        if (!$otras) {
            $s[] = [true, 'No coincide con ninguna otra ficha (nombre, teléfono, web o email).'];
        }
        $s = array_map(fn ($x) => ['ok' => $x[0], 'texto' => $x[1]], $s);
        usort($s, fn ($a, $b) => $a['ok'] <=> $b['ok']);
        return $s;
    }

    /** Dominio de una web sin «www.», en minúsculas ('' si no hay). */
    public static function dominioWeb(string $web): string
    {
        return (string) preg_replace('/^www\./', '', mb_strtolower((string) parse_url($web, PHP_URL_HOST)));
    }

    /** Dominio cuyos correos demuestran que la ficha es suya ('' si su web no sirve para eso). */
    public static function dominioPropio(string $web): string
    {
        $sitio = self::dominioWeb($web);
        return !str_contains($sitio, '.') || preg_match(self::CORREO_GRATUITO, $sitio) || preg_match(self::SITIO_COMPARTIDO, $sitio) ? '' : $sitio;
    }

    /** @return array{0: bool, 1: string} */
    private static function dominio(string $email, string $web): array
    {
        $correo = mb_strtolower(substr((string) strrchr($email, '@'), 1));
        $sitio = self::dominioWeb($web);
        return match (true) {
            $correo === '' => [false, 'La ficha no tiene email.'],
            $sitio !== '' && ($sitio === $correo || str_ends_with($sitio, '.' . $correo)) => [true, "El email es del dominio de su web ($correo)."],
            (bool) preg_match(self::CORREO_GRATUITO, $correo) => [false, "Usa un email gratuito ($correo): no demuestra que sea de la empresa." . ($sitio === '' ? ' Tampoco ha puesto web.' : '')],
            $sitio === '' => [false, "No ha puesto web; el email es de $correo."],
            default => [false, "El email ($correo) no es del dominio de su web ($sitio)."],
        };
    }
}
