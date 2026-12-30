<?php
declare(strict_types=1);

/**
 * Arranque común de los puntos de entrada PHP (formulario, acciones, panel, eventos).
 * Devuelve la instancia de App.
 */
// En el servidor, desde la primera línea: un fallo al arrancar tiene que dar 500 y quedar registrado, no un 200 con el error.
$datosServidor = dirname(__DIR__, 2) . '/aguasincal-data';
if (is_dir($datosServidor)) {
    if (!is_dir($datosServidor . '/logs')) {
        mkdir($datosServidor . '/logs', 0750, true);
    }
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', $datosServidor . '/logs/php-error.log');
}

set_exception_handler(static function (\Throwable $e): void {
    error_log('[aguasincal] ' . $e::class . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
    }
    echo 'Ha ocurrido un error. Inténtalo de nuevo en unos minutos o escríbenos.';
});

require dirname(__DIR__) . '/vendor/autoload.php';
header_remove('X-Powered-By');

$app = \AguaSinCal\App::desdeEntorno(dirname(__DIR__));

date_default_timezone_set('Europe/Madrid');
if ($app->esProduccion()) {
    $logs = $app->datos . '/logs';
    if (!is_dir($logs)) {
        mkdir($logs, 0750, true);
    }
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', $logs . '/php-error.log');
}

// Tareas diarias (copia de la base de datos, anonimización, purga) sin cron: al terminar la petición,
// después de enviar la respuesta, como mucho una vez cada 24 horas.
if (PHP_SAPI !== 'cli') {
    register_shutdown_function(static function () use ($app): void {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        $tareas = new \AguaSinCal\Mantenimiento($app);
        $tareas->siToca(time());
        $tareas->reintentarSiToca(time());
    });
}

return $app;
