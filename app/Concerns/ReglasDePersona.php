<?php

declare(strict_types=1);

namespace App\Concerns;

/**
 * Reglas nativas de los datos de una persona (RN-06, RN-07, RN-08). Los valores llegan ya
 * normalizados (`Normalizador`, en `prepareForValidation()`); los mensajes salen de `lang/es`.
 */
trait ReglasDePersona
{
    /** @return array<int, string> */
    protected function reglasCedula(): array
    {
        return ['required', 'digits_between:3,11'];
    }

    /** @return array<int, string> */
    protected function reglasTelefono(bool $requerido = true): array
    {
        return [$requerido ? 'required' : 'nullable', 'digits_between:7,10'];
    }

    /**
     * El largo se mide sobre el texto ya colapsado (RN-08): el FormRequest debe aplicar
     * `Str::squish` en `prepareForValidation()`; si no, los espacios sobrantes cuentan para el mínimo.
     *
     * @return array<int, string>
     */
    protected function reglasNombre(int $max = 120): array
    {
        return ['required', 'string', 'min:5', "max:{$max}"];
    }
}
