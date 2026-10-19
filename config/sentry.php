<?php

declare(strict_types=1);

use App\Support\MonitoreoErrores;

/*
|--------------------------------------------------------------------------
| Monitoreo de errores del servidor (RNF-11, doc 09 §10)
|--------------------------------------------------------------------------
|
| Sin SENTRY_LARAVEL_DSN no se envía nada. Los valores que protegen los datos personales
| (Ley 1581) son fijos: no se pueden encender desde el .env.
|
*/

return [

    'dsn' => env('SENTRY_LARAVEL_DSN'),

    'release' => env('SENTRY_RELEASE'),

    // Vacío: el de Laravel (APP_ENV).
    'environment' => env('SENTRY_ENVIRONMENT'),

    'sample_rate' => 1.0,

    // Sin medición de rendimiento, perfiles, logs ni métricas: solo errores.
    'traces_sample_rate' => null,
    'profiles_sample_rate' => null,
    'enable_logs' => false,
    'enable_metrics' => false,

    // Ni usuario, ni IP, ni cookies, ni cabeceras, ni cuerpo de la petición.
    'send_default_pii' => false,

    // Último filtro antes de enviar: quita lo que quede de la petición y enmascara cédulas,
    // teléfonos, correos y valores de SQL en los mensajes.
    'before_send' => [MonitoreoErrores::class, 'evento'],
    'before_breadcrumb' => [MonitoreoErrores::class, 'miga'],

    'ignore_transactions' => ['/up'],

    'breadcrumbs' => [
        'logs' => true,
        // Las claves de caché llevan el usuario de los límites de ingreso.
        'cache' => false,
        'livewire' => false,
        'sql_queries' => true,
        'sql_bindings' => false,
        'queue_info' => true,
        'command_info' => true,
        // La app no hace peticiones HTTP salientes.
        'http_client_requests' => false,
        'notifications' => true,
    ],

    'tracing' => [
        'sql_bindings' => false,
        'default_integrations' => false,
    ],

];
