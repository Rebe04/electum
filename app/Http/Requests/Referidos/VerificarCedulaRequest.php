<?php

declare(strict_types=1);

namespace App\Http\Requests\Referidos;

use App\Concerns\ReglasDePersona;
use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;

/** Verificación en vivo de una cédula (RF-REF-04); `excluir` es el registro que se edita. */
final class VerificarCedulaRequest extends FormRequest
{
    use ReglasDePersona;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['cedula' => Normalizador::cedula($this->query('cedula'))]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'cedula' => $this->reglasCedula(),
            'excluir' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function cedula(): string
    {
        return (string) $this->validated('cedula');
    }

    public function excluir(): ?int
    {
        $excluir = $this->validated('excluir');

        return is_numeric($excluir) ? (int) $excluir : null;
    }
}
