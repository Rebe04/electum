<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Usuario;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * El código no coincide, sin distinguir mayúsculas, con el código ni con el usuario de ingreso de
 * otra cuenta (RF-USU-03, RF-USU-05). `Rule::unique` compara con `=` y los índices son sobre `lower()`.
 */
final class CodigoLibre implements ValidationRule
{
    public function __construct(private readonly ?Usuario $excepto = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        $ocupado = Usuario::query()
            ->where(fn ($q) => $q->whereRaw('lower(codigo) = lower(?)', [$value])->orWhereRaw('lower(usuario) = lower(?)', [$value]))
            ->when($this->excepto !== null, fn ($q) => $q->whereKeyNot($this->excepto?->id))
            ->exists();

        if ($ocupado) {
            $fail('usuarios.codigo_repetido')->translate(['codigo' => $value]);
        }
    }
}
