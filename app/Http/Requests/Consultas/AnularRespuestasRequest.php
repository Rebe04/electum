<?php

declare(strict_types=1);

namespace App\Http\Requests\Consultas;

use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** Anular una o varias respuestas de una consulta (RF-CON-07): ids y motivo de hasta 200 caracteres. */
final class AnularRespuestasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['motivo' => Str::squish(Normalizador::cadena($this->input('motivo')))]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'respuestas' => ['required', 'array', 'min:1', 'max:5000'],
            'respuestas.*' => ['required', 'integer', 'min:1'],
            'motivo' => ['required', 'string', 'max:200'],
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        $ids = $this->validated('respuestas');

        return is_array($ids) ? array_values(array_unique(array_map(intval(...), $ids))) : [];
    }
}
