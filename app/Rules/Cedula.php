<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Normalizador;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Cédula obligatoria de 3 a 11 dígitos tras quitar espacios, puntos, comas y guiones (RN-06, util.js:95).
 * El valor a guardar se obtiene con Normalizador::cedula().
 */
class Cedula implements ValidationRule
{
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $cedula = Normalizador::limpiarCedula($value);

        if ($cedula === '') {
            $fail('El campo "Cédula" es obligatorio.');
        } elseif (! preg_match('/^\d{3,11}$/', $cedula)) {
            $fail('La cédula debe tener solo números (entre 3 y 11 dígitos).');
        }
    }
}
