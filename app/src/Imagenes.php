<?php
declare(strict_types=1);

namespace AguaSinCal;

/**
 * Ilustración de cada página: la que se enseña al compartirla y la que proponemos a Google para sus resultados.
 * Son escenas 3D de ilustraciones/web.py, que scripts/ilustraciones.js pasa a assets/img/.
 * Una guía o un servicio nuevo tiene la suya si la escena se llama como el último tramo de su URL.
 */
final class Imagenes
{
    /** nombre => qué se ve (texto alternativo) */
    public const DIBUJOS = [
        'inicio' => 'Encimera de cocina con un grifo de agua filtrada llenando un vaso',
        'descalcificadores' => 'Descalcificador instalado en un lavadero, junto a la lavadora y un saco de sal',
        'osmosis-inversa' => 'Equipo de ósmosis inversa bajo el fregadero, conectado a su grifo',
        'flujo-directo' => 'Equipo de ósmosis de flujo directo, estrecho y sin depósito, enchufado bajo el fregadero',
        'filtros-agua' => 'Dos filtros de agua instalados en una tubería de cobre',
        'fuentes-agua-empresas' => 'Fuente de agua fría y caliente en una oficina',
        'mantenimiento-reparacion' => 'Descalcificador con la tapa abierta y una caja de herramientas al lado',
        'osmosis-hosteleria' => 'Barra de bar con cafetera, una taza de café y un grifo de agua filtrada',
        'calculadora-descalcificador' => 'Tres descalcificadores de distinto tamaño',
        'dureza-agua' => 'Vaso de agua con tiras para medir la dureza y su carta de colores',
        'agua-dura-girona-tarragona' => 'Mapas de la dureza del agua por municipio en Girona y en Tarragona',
        'dureza-blanda' => 'Grifo de cocina limpio, sin restos de cal',
        'dureza-media' => 'Grifo de cocina con algunas gotas secas de cal',
        'dureza-dura' => 'Grifo de cocina con manchas de cal',
        'dureza-muy-dura' => 'Grifo de cocina cubierto de restos de cal',
        'empresas' => 'Exposición con un descalcificador, un equipo de ósmosis y una fuente de agua',
        'agua-dura-que-es' => 'Grifo y tetera con manchas de cal',
        'alquiler-o-compra-osmosis' => 'Equipo de ósmosis junto a un contrato, monedas y un calendario',
        'cada-cuanto-cambiar-filtros-osmosis' => 'Filtros de ósmosis usados, marrones, junto a otros nuevos',
        'descalcificador-no-gasta-sal' => 'Descalcificador con la tapa abierta y el depósito lleno de sal',
        'descalcificador-o-osmosis' => 'Descalcificador a la izquierda y equipo de ósmosis inversa a la derecha',
        'descalcificador-pierde-agua' => 'Descalcificador con un charco de agua en el suelo',
        'sal-para-descalcificador' => 'Descalcificador abierto con sal y, al lado, un cuenco con pastillas, dos bloques y un saco de sal',
        'osmosis-flujo-directo-o-deposito' => 'A la izquierda, una ósmosis con sus filtros y su depósito; a la derecha, una de flujo directo, en un solo equipo',
        'jarra-filtro-grifo-u-osmosis' => 'Encimera con un filtro en la boca del grifo, un grifo de ósmosis llenando un vaso y una jarra con filtro',
        'descalcificador-sin-sal' => 'Descalcificador con su saco de sal y, en la tubería de al lado, imanes y un aparato antical electrónico',
        'fuente-agua-oficina-alquiler' => 'Fuente de agua con botella en una oficina, junto a un calendario',
        'mantenimiento-descalcificador' => 'Descalcificador abierto con dos sacos de sal al lado',
        'osmosis-no-para-de-tirar-agua' => 'Equipo de ósmosis que tira agua por el tubo rojo a un cubo',
        'precio-descalcificador' => 'Descalcificador junto a un presupuesto, una calculadora y monedas',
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
