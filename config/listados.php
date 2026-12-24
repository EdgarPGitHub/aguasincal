<?php
/**
 * Listados del directorio de empresas (/empresas/{provincia}/{municipio}/).
 */
return [
    /**
     * Piloto (24-dic-2026): páginas propias por servicio, /empresas/{provincia}/{municipio}/{servicio}/.
     * Solo donde Google ya nos muestra para ese servicio. No ampliar sin medir antes (docs/HISTORIAL.md, «Listados»).
     * servicio => códigos INE
     */
    'servicio_municipio' => [
        'osmosis-inversa' => [
            '08019', // Barcelona
            '08101', // L'Hospitalet de Llobregat
            '08279', // Terrassa
            '08187', // Sabadell
            '08015', // Badalona
        ],
    ],

    /**
     * El sitemap lleva los municipios donde tiene su sede alguna empresa y, además, los que tengan estos habitantes
     * o estén en la lista (Google ya los muestra). Siempre con el mínimo de empresas para indexar.
     */
    'sitemap_habitantes' => 50000,
    'sitemap_municipios' => [
        '08120', // Matadepera
        '08126', // Montgat
        '43038', // Cambrils
    ],
];
