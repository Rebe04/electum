<?php

declare(strict_types=1);

use App\Models\Usuario;

return [

    /*
    |--------------------------------------------------------------------------
    | Autenticación (doc 04 §2.2, doc 07 F2.1)
    |--------------------------------------------------------------------------
    |
    | Un solo guard de sesión sobre la tabla `usuarios`. No hay recuperación
    | de contraseña por correo: el administrador o el coordinador restablecen
    | la clave (RF-USU-06), así que no se configura ningún password broker.
    |
    */

    /*
    | Duración mínima (microsegundos) de un intento de ingreso fallido: iguala el tiempo
    | de "usuario inexistente" y "clave errada". Debe superar lo que tarda Argon2id
    | (Hash::check). Los ingresos correctos no esperan.
    */

    'timebox_duration' => (int) env('AUTH_TIMEBOX_DURATION', 1000000),

    'defaults' => [
        'guard' => 'web',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'usuarios',
        ],
    ],

    /*
    | `usuarios_activos` es el provider Eloquent con `activo = true` (AppServiceProvider):
    | una cuenta desactivada no ingresa y su sesión abierta deja de resolverse.
    */

    'providers' => [
        'usuarios' => [
            'driver' => 'usuarios_activos',
            'model' => Usuario::class,
        ],
    ],

];
