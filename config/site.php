<?php
/**
 * Datos públicos del sitio. Nada secreto aquí: contraseñas y claves van en config.local.php (servidor).
 *
 * Teléfono y WhatsApp: NO se editan aquí. Se configuran con las variables TELEFONO y WHATSAPP
 * de GitHub (Settings → Secrets and variables → Actions → Variables) y se aplican al desplegar.
 * Mientras estén vacías, la web no muestra los botones de llamar ni de WhatsApp.
 */
return [
    'nombre' => 'AguaSinCal',
    'url' => 'https://aguasincal.es',
    'idioma' => 'es-ES',

    // Archivos de verificación de Google Search Console (propiedad https://aguasincal.es/, cuenta de Edgar).
    // No quitarlos: Google comprueba de vez en cuando que siguen ahí.
    'verificacion_google' => ['googlea53576292087bba5.html'],

    // Clave de IndexNow (Bing, Yandex…): se publica en /<clave>.txt y el despliegue avisa de las páginas cambiadas.
    // Es pública por diseño. Si se cambia, el siguiente despliegue publica la nueva.
    'indexnow_clave' => '18985ca29563e806a46cf672aac31e22',

    // Se rellenan desde las variables TELEFONO y WHATSAPP (ver arriba).
    'telefono_visible' => '',
    'telefono_enlace' => '',
    'whatsapp' => '',
    'email_publico' => 'info@aguasincal.es',

    // Titular de la web (aviso legal / privacidad).
    'titular' => [
        'nombre' => 'Edgar Ponce Anducas',
        'nif' => '47642272A',
        'domicilio' => 'Pau Claris 3, 08950 Esplugues de Llobregat (Barcelona)',
        'email' => 'info@aguasincal.es',
    ],

    // Persona que revisa técnicamente las guías (sin foto).
    'revisor_tecnico' => [
        'nombre' => '',
        'cargo' => '',
        'empresa' => '',
    ],

    // Marcas propias / colaboradoras para la franja de confianza.
    // ['nombre' => '', 'logo' => '/img/marcas/x.svg', 'url' => 'https://...']
    'marcas' => [],
];
