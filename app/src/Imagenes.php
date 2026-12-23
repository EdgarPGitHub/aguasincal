<?php
declare(strict_types=1);

namespace AguaSinCal;

/**
 * Ilustración de cada página: la que se enseña al compartirla y la que proponemos a Google para sus resultados.
 * Los dibujos están en ilustraciones/dibujos.js y se exportan a assets/img/ con scripts/ilustraciones.js.
 * Una guía o un servicio nuevo tiene la suya si el dibujo se llama como el último tramo de su URL.
 */
final class Imagenes
{
    /** nombre => qué se ve (texto alternativo) */
    public const DIBUJOS = [
        'inicio' => 'Casa con un descalcificador y gotas de agua sin cal',
        'descalcificadores' => 'Descalcificador que recibe agua con cal y la devuelve sin cal',
        'osmosis-inversa' => 'Equipo de ósmosis inversa con tres filtros y membrana, junto a un vaso de agua',
        'filtros-agua' => 'Dos filtros de agua',
        'fuentes-agua-empresas' => 'Fuente de agua fría y caliente junto a un vaso',
        'mantenimiento-reparacion' => 'Descalcificador revisado por un técnico, con una llave inglesa',
        'osmosis-hosteleria' => 'Taza de café y vaso de agua filtrada',
        'calculadora-descalcificador' => 'Calculadora junto a un descalcificador',
        'dureza-agua' => 'Indicador de dureza del agua, de blanda a muy dura',
        'dureza-blanda' => 'Indicador de dureza en la zona verde: agua blanda',
        'dureza-media' => 'Indicador de dureza en la zona amarilla: agua moderadamente dura',
        'dureza-dura' => 'Indicador de dureza en la zona naranja: agua dura',
        'dureza-muy-dura' => 'Indicador de dureza en la zona roja: agua muy dura',
        'empresas' => 'Local de una empresa de tratamiento de agua señalado en el mapa',
        'agua-dura-que-es' => 'Grifo con cal incrustada del que cae agua con calcio y magnesio',
        'alquiler-o-compra-osmosis' => 'Calendario de cuotas frente a un pago en euros',
        'cada-cuanto-cambiar-filtros-osmosis' => 'Filtro de ósmosis junto a un calendario',
        'descalcificador-no-gasta-sal' => 'Descalcificador junto a un saco de sal lleno y una señal de aviso',
        'descalcificador-o-osmosis' => 'Descalcificador a un lado y equipo de ósmosis inversa al otro',
        'descalcificador-pierde-agua' => 'Descalcificador con un charco de agua en la base',
        'fuente-agua-oficina-alquiler' => 'Fuente de agua de oficina con un calendario y una moneda',
        'mantenimiento-descalcificador' => 'Descalcificador con un saco de sal y una llave inglesa',
        'osmosis-no-para-de-tirar-agua' => 'Equipo de ósmosis que tira agua por el desagüe',
        'precio-descalcificador' => 'Descalcificador junto a monedas de euro',
    ];

    /**
     * @param float|null $fh dureza, en las páginas de un municipio
     * @return array{nombre: string, jpg: string, webp: string, alt: string, propia: bool} propia: dibujada para esa página
     */
    public static function dePagina(string $ruta, ?float $fh = null): array
    {
        $tramos = array_values(array_filter(explode('/', $ruta), fn ($t) => $t !== ''));
        $primero = $tramos[0] ?? 'inicio';
        $ultimo = $tramos ? $tramos[count($tramos) - 1] : 'inicio';
        $nivel = $fh !== null ? 'dureza-' . Agua::categoria($fh)['clave'] : '';
        $propia = false;
        if ($primero === 'dureza-agua') {
            $nombre = count($tramos) === 3 && isset(self::DIBUJOS[$nivel]) ? $nivel : 'dureza-agua';
        } elseif (in_array($primero, ['empresas', 'empresa'], true)) {
            $nombre = 'empresas';
        } elseif (isset(self::DIBUJOS[$ultimo])) {
            $nombre = $ultimo;
            $propia = true;
        } else {
            $nombre = isset(self::DIBUJOS[$primero]) ? $primero : ($primero === 'videos' ? 'descalcificadores' : 'inicio');
        }
        return ['nombre' => $nombre, 'jpg' => "img/$nombre.jpg", 'webp' => "img/$nombre.webp", 'alt' => self::DIBUJOS[$nombre], 'propia' => $propia];
    }
}
