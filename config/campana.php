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

return [

    // Formato "Departamento/Municipio". Se valida contra la tabla municipios al arrancar.
    'municipio_predeterminado' => env('MUNICIPIO_PREDETERMINADO', 'Meta/San Martín'),

    // Casilla obligatoria de autorización de tratamiento de datos (Ley 1581 de 2012, RN-12).
    'autorizacion_datos' => (bool) env('AUTORIZACION_DATOS', true),

    // Consulta oficial del lugar de votación (RF-REF-10); la app no consulta por su cuenta.
    'registraduria_url' => env('REGISTRADURIA_URL', 'https://wsp.registraduria.gov.co/censo/consultar/'),

    'sesion_dias_maximo' => (int) env('SESION_DIAS_MAXIMO', 3),

    'respaldo_cada_horas' => (int) env('RESPALDO_CADA_HORAS', 24),

    'respaldos_conservar' => (int) env('RESPALDOS_CONSERVAR', 30),

    'admin_clave_inicial' => env('ADMIN_CLAVE_INICIAL', ''),

    // Colombia: UTC-5 todo el año.
    'zona_horaria' => env('ZONA_HORARIA_LOCAL', 'America/Bogota'),

];
