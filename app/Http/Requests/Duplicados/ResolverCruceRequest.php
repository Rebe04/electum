<?php

declare(strict_types=1);

namespace App\Http\Requests\Duplicados;

use App\Concerns\ReglasDePersona;
use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;

/** Resolver un cruce (RF-DUP-02): la cédula del cruce y el registro que se conserva. */
final class ResolverCruceRequest extends FormRequest
{
    use ReglasDePersona;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['cedula' => Normalizador::cedula($this->input('cedula'))]);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'cedula' => $this->reglasCedula(),
            'conservar_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function cedula(): string
    {
        return (string) $this->validated('cedula');
    }

    public function conservarId(): int
    {
        return (int) $this->validated('conservar_id');
    }
}
