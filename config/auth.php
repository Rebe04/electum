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

    'defaults' => [
        'guard' => 'web',
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'usuarios',
        ],
    ],

    'providers' => [
        'usuarios' => [
            'driver' => 'eloquent',
            'model' => Usuario::class,
        ],
    ],

];
