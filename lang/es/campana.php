<?php

declare(strict_types=1);

return [
    'instalar' => [
        'ya_existe' => 'Ya existe un administrador. No se hizo ningún cambio.',
        'cuenta_ocupada' => 'Ya existe una cuenta con el código A-001 o el usuario "admin". Use: php artisan campana:crear-admin',
        'creado' => <<<'TXT'
 ADMINISTRADOR INICIAL CREADO
   Usuario:    :usuario
   Contraseña: :clave
 Guárdela. Se pedirá cambiarla al primer ingreso.
TXT,
    ],

    'crear_admin' => [
        'restablecido' => 'Contraseña restablecida para ":usuario" (ahora es administrador).',
        'creado' => 'Administrador ":usuario" creado con código :codigo.',
        'clave' => <<<'TXT'
Contraseña temporal: :clave
Se pedirá cambiarla al primer ingreso.
TXT,
    ],

    'soporte' => [
        'creado' => 'Usuario de soporte ":usuario" creado.',
        'restablecido' => 'Contraseña restablecida para el usuario de soporte ":usuario".',
        'ocupado' => 'Ya existe otra cuenta con el código :codigo o el usuario ":usuario". No se hizo ningún cambio.',
    ],
];
