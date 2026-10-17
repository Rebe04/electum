<?php

declare(strict_types=1);

// Cambio de la propia contraseña (RF-AUT-05): mensajes con el rótulo de la pantalla, solo para
// ese formulario (App\Http\Requests\Auth\PasswordUpdateRequest::messages()).
return [
    'min' => 'La nueva contraseña debe tener al menos :min caracteres.',
    'max' => 'La nueva contraseña debe tener como máximo :max caracteres.',
    'confirmed' => 'La nueva contraseña y su confirmación no coinciden.',
    'different' => 'La nueva contraseña debe ser diferente de la actual.',
    'letras' => 'La nueva contraseña debe contener al menos una letra.',
    'digitos' => 'La nueva contraseña debe contener al menos un número.',
];
