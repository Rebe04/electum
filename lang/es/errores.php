<?php

declare(strict_types=1);

return [
    // Avisos (flash `toast`, tipo `aviso`) y respuestas JSON.
    'sesion_terminada' => 'Su sesión terminó. Ingrese de nuevo.',
    'pagina_vencida' => 'La página venció. Intente de nuevo.',
    'cambiar_clave' => 'Debe cambiar su contraseña.',

    // Página de error (`resources/js/pages/error.tsx`), por estado HTTP.
    403 => [
        'titulo' => 'Sin permiso',
        'descripcion' => 'No tiene permiso para esta acción.',
    ],
    404 => [
        'titulo' => 'No encontrado',
        'descripcion' => 'La página o el registro que busca no existe.',
    ],
    419 => [
        'titulo' => 'Página vencida',
        'descripcion' => 'La página venció. Intente de nuevo.',
    ],
    429 => [
        'titulo' => 'Demasiadas solicitudes',
        'descripcion' => 'Hizo demasiadas solicitudes en poco tiempo. Espere un momento e intente de nuevo.',
    ],
    500 => [
        'titulo' => 'Error inesperado',
        'descripcion' => 'Ocurrió un error inesperado. Intente de nuevo.',
    ],
    503 => [
        'titulo' => 'En mantenimiento',
        'descripcion' => 'El sistema está en mantenimiento. Intente de nuevo en unos minutos.',
    ],
];
