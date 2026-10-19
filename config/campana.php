<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Configuración de la campaña (doc 03 §6)
|--------------------------------------------------------------------------
|
| El nombre de la campaña es APP_NAME (config('app.name')). La inactividad de la
| sesión es SESSION_LIFETIME (config('session.lifetime')).
|
*/

// Los enteros vacíos, no numéricos o menores que 1 toman su valor por defecto.
return [

    // Formato "Departamento/Municipio". Se valida contra la tabla municipios al arrancar.
    'municipio_predeterminado' => env('MUNICIPIO_PREDETERMINADO', 'Meta/San Martín'),

    // Casilla obligatoria de autorización de tratamiento de datos (Ley 1581 de 2012, RN-12).
    // Activa por defecto: solo 0/false/no/off la desactivan (vacío o cualquier otro valor la deja activa).
    // env() ya convierte el texto "false" en false, por eso se compara también con false.
    'autorizacion_datos' => ! (
        env('AUTORIZACION_DATOS') === false
        || in_array(mb_strtolower(trim((string) env('AUTORIZACION_DATOS'))), ['0', 'false', 'no', 'off'], true)
    ),

    // Consulta oficial del lugar de votación (RF-REF-10); la app no consulta por su cuenta.
    'registraduria_url' => env('REGISTRADURIA_URL', 'https://wsp.registraduria.gov.co/censo/consultar/'),

    'sesion_dias_maximo' => filter_var(env('SESION_DIAS_MAXIMO'), FILTER_VALIDATE_INT, ['options' => ['default' => 3, 'min_range' => 1]]),

    'respaldo_cada_horas' => filter_var(env('RESPALDO_CADA_HORAS'), FILTER_VALIDATE_INT, ['options' => ['default' => 24, 'min_range' => 1]]),

    'respaldos_conservar' => filter_var(env('RESPALDOS_CONSERVAR'), FILTER_VALIDATE_INT, ['options' => ['default' => 30, 'min_range' => 1]]),
    // En el disco del servidor se guardan menos (cada respaldo trae todas las fotos); los demás en Spaces.
    'respaldos_conservar_local' => filter_var(env('RESPALDOS_CONSERVAR_LOCAL'), FILTER_VALIDATE_INT, ['options' => ['default' => 7, 'min_range' => 1]]),

    'admin_clave_inicial' => env('ADMIN_CLAVE_INICIAL', ''),

    // RNF-12: detrás de Cloudflare (nube naranja) se acepta X-Forwarded-For desde sus rangos.
    'detras_de_cloudflare' => filter_var(env('DETRAS_DE_CLOUDFLARE', false), FILTER_VALIDATE_BOOL),

    // RNF-11: DSN de Sentry del navegador. Lo compila Vite (VITE_SENTRY_DSN); aquí se lee para que la
    // CSP admita su servidor. Vacío: el navegador no carga ni envía nada.
    'sentry_navegador' => env('VITE_SENTRY_DSN'),

    // Colombia: UTC-5 todo el año.
    'zona_horaria' => env('ZONA_HORARIA_LOCAL', 'America/Bogota'),

];
