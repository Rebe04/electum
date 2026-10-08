<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Normalizador;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Teléfono de 7 a 10 dígitos tras normalizar (RN-07, util.js:102).
 * El valor a guardar se obtiene con Normalizador::telefono().
 */
class Telefono implements ValidationRule
{
    public bool $implicit = true;

    public function __construct(private readonly bool $requerido = true) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $telefono = Normalizador::telefono($value);

        if ($telefono === null) {
            if ($this->requerido) {
                $fail('El campo "Teléfono" es obligatorio.');
            }
        } elseif (! preg_match('/^\d{7,10}$/', $telefono)) {
            $fail('El teléfono debe tener entre 7 y 10 dígitos.');
        }
    }
}
