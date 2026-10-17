<?php

declare(strict_types=1);

namespace App\Http\Requests\Referidos;

use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** Descartar un registro con un motivo opcional (RF-REF-07). */
final class DescartarReferidoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('motivo'))) {
            $motivo = Str::squish(Normalizador::cadena($this->input('motivo')));
            $this->merge(['motivo' => $motivo === '' ? null : $motivo]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['motivo' => ['nullable', 'string', 'max:200']];
    }

    /** Motivo escrito; sin motivo, el predeterminado. */
    public function motivo(): string
    {
        $motivo = $this->validated('motivo');

        return is_string($motivo) ? $motivo : __('referidos.motivo_predeterminado');
    }
}
