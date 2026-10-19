<?php

declare(strict_types=1);

namespace App\Http\Requests\Referidos;

use App\Concerns\ReglasDePersona;
use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Verificación en vivo del teléfono (RF-REF-12): `cedula` es la escrita en el formulario (la
 * misma persona no cuenta) y `excluir`, el registro que se edita.
 */
final class VerificarTelefonoRequest extends FormRequest
{
    use ReglasDePersona;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $cedula = Normalizador::cedula($this->query('cedula'));

        $this->merge([
            'telefono' => Normalizador::telefono($this->query('telefono')),
            'cedula' => $cedula === '' ? null : $cedula,
        ]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'telefono' => $this->reglasTelefono(),
            'cedula' => ['nullable', 'digits_between:3,11'],
            'excluir' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function telefono(): string
    {
        return (string) $this->validated('telefono');
    }

    public function cedula(): ?string
    {
        $cedula = $this->validated('cedula');

        return is_string($cedula) ? $cedula : null;
    }

    public function excluir(): ?int
    {
        $excluir = $this->validated('excluir');

        return is_numeric($excluir) ? (int) $excluir : null;
    }
}
