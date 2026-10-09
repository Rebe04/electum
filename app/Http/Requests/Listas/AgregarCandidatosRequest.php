<?php

declare(strict_types=1);

namespace App\Http\Requests\Listas;

/** Carga en bloque de candidatos del E-14 (RF-LIS-06): mismas reglas de líneas que RF-LIS-02. */
final class AgregarCandidatosRequest extends AgregarElementosRequest
{
    /** @return array<string, string> */
    public function messages(): array
    {
        return ['nombres.required' => __('listas.candidatos_requeridos')];
    }
}
