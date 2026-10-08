<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Normalizador;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Texto con espacios colapsados y recortado, con largo mínimo y máximo (RN-08, util.js:84).
 * El valor a guardar se obtiene con Normalizador::texto().
 */
class TextoNormalizado implements ValidationRule
{
    public bool $implicit = true;

    public function __construct(
        private readonly string $campo,
        private readonly int $max = 120,
        private readonly int $min = 1,
        private readonly bool $requerido = true,
    ) {}

    public static function opcional(string $campo, int $max = 120): self
    {
        return new self($campo, $max, 1, false);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $texto = Normalizador::texto($value);

        if ($texto === null) {
            if ($this->requerido) {
                $fail("El campo \"{$this->campo}\" es obligatorio.");
            }

            return;
        }

        $largo = mb_strlen($texto);

        if ($largo < $this->min) {
            $fail("El campo \"{$this->campo}\" es demasiado corto.");
        } elseif ($largo > $this->max) {
            $fail("El campo \"{$this->campo}\" es demasiado largo (máximo {$this->max} caracteres).");
        }
    }
}
