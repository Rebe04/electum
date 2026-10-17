<?php

declare(strict_types=1);

namespace App\Http\Requests\Referidos;

use App\Models\Referido;

/** Registrar una persona a nombre de quien registra (RF-REF-03); la autorización de datos es RN-12. */
final class RegistrarReferidoRequest extends DatosReferidoRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function referidoEditado(): ?Referido
    {
        return null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'autorizacion_datos' => config('campana.autorizacion_datos') ? ['accepted'] : ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'autorizacion_datos.accepted' => __('referidos.autorizacion')];
    }

    /** Con la autorización desactivada se guarda lo que se marcó (falso si no se envió). */
    public function autorizoDatos(): bool
    {
        return $this->boolean('autorizacion_datos');
    }
}
