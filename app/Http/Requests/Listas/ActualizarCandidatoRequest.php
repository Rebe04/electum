<?php

declare(strict_types=1);

namespace App\Http\Requests\Listas;

use Illuminate\Validation\Rule;

/** Edición de un candidato (RF-LIS-06): nombre, activo o mover `arriba`/`abajo` en el tarjetón. */
final class ActualizarCandidatoRequest extends ActualizarElementoRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'mover' => ['sometimes', Rule::in(['arriba', 'abajo'])],
        ];
    }

    /** @return 'arriba'|'abajo'|null */
    public function direccion(): ?string
    {
        return match ($this->validated('mover')) {
            'arriba' => 'arriba',
            'abajo' => 'abajo',
            default => null,
        };
    }
}
