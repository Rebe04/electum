<?php

declare(strict_types=1);

namespace App\Http\Requests\Almacen;

use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** Motivo de la anulación de un movimiento (RF-ALM-07). */
final class AnularMovimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['motivo' => Str::squish(Normalizador::cadena($this->input('motivo')))]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['motivo' => ['required', 'string', 'min:5', 'max:200']];
    }

    public function motivo(): string
    {
        return (string) $this->validated('motivo');
    }
}
