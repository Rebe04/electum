<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Código de usuario: letras, números y guiones, máximo 20 (RF-USU-01, usuarios.js:26).
 * Se compara en mayúsculas; el valor a guardar es CodigoUsuario::normalizar().
 */
class CodigoUsuario implements ValidationRule
{
    public static function normalizar(mixed $valor): string
    {
        return mb_strtoupper(trim(is_scalar($valor) ? (string) $valor : ''));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/^[A-Z0-9][A-Z0-9-]{0,19}$/', self::normalizar($value))) {
            $fail('El código solo puede tener letras, números y guiones (máximo 20).');
        }
    }
}
