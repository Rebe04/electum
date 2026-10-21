<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * El nombre no coincide, sin distinguir mayúsculas, con ninguno de los elementos de la consulta
 * (RF-LIS-03). `Rule::unique` compara con `=` y los índices de doc 04 son sobre `lower(nombre)`.
 */
final class NombreLibre implements ValidationRule
{
    /** @param  Builder<covariant Model>  $otros  elementos con los que no puede coincidir (sin el propio) */
    public function __construct(private readonly Builder $otros, private readonly string $mensaje = 'listas.nombre_repetido') {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $this->otros->clone()->whereRaw('lower(nombre) = lower(?)', [$value])->exists()) {
            $fail($this->mensaje)->translate();
        }
    }
}
