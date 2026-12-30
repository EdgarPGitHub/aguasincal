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
            '17079', // Girona: 90 búsquedas al mes de «osmosis girona»
            '43123', // Reus: 40
            '43148', // Tarragona: 20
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
        '08270', // Sitges
        '08076', // Esparreguera
        '08046', // Cardedeu
        '08115', // Martorelles
        '03093', // Novelda
        '46078', // Burjassot
        '46223', // Sedaví
        '43038', // Cambrils
    ],

    /** Poblaciones enlazadas desde la portada: con búsquedas reales (30-dic-2026) y al menos 3 empresas. */
    'portada' => [
        'Barcelona' => ['08019', '08101', '08015', '08279', '08187', '08121', '08205', '08184', '08301', '08077', '08169', '08114'],
        'Girona y Tarragona' => ['17079', '17155', '17023', '17095', '43123', '43148', '43038', '43905'],
        'Valencia y Alicante' => ['46250', '46190', '46244', '46102', '03014', '03065'],
        'Málaga' => ['29054', '29070', '29069'],
    ],
];
