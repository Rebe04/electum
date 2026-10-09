<?php

declare(strict_types=1);

namespace App\Rules;

use App\Exceptions\MesasInvalidas;
use App\Support\MesasParser;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Lista de mesas escrita como "1, 2, 5-7" (RF-TES-02). Vacía es válida; use `required` si es obligatoria.
 */
final class Mesas implements ValidationRule
{
    public function __construct(private readonly ?int $mesasDelPuesto = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            MesasParser::leer(is_string($value) ? $value : '', $this->mesasDelPuesto);
        } catch (MesasInvalidas $e) {
            $fail($e->getMessage())->translate($e->reemplazos);
        }
    }
}
