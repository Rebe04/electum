<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Normalizador;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Contraseña nueva: 8 a 200 caracteres, con letras y números (RF-AUT-05, auth.js:44).
 */
class ClaveSegura implements ValidationRule
{
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $clave = Normalizador::cadena($value);
        $largo = mb_strlen($clave);

        if ($largo < 8) {
            $fail('La contraseña debe tener al menos 8 caracteres.');
        } elseif ($largo > 200) {
            $fail('La contraseña es demasiado larga.');
        } elseif (! preg_match('/[A-Za-zÁÉÍÓÚáéíóúÑñ]/u', $clave) || ! preg_match('/\d/', $clave)) {
            $fail('La contraseña debe combinar letras y números.');
        }
    }
}
