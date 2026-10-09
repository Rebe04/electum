<?php

declare(strict_types=1);

namespace App\Http\Requests\Listas;

use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use Illuminate\Database\Eloquent\Builder;

/** Edición de un puesto (RF-LIS-03): además, las mesas (vacío o 1–500); nombre único por municipio. */
final class ActualizarPuestoRequest extends ActualizarElementoRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'mesas' => ['sometimes', 'nullable', 'integer', 'between:1,500'],
        ];
    }

    /** @return Builder<covariant Puesto|Barrio|Responsabilidad|Candidato> */
    protected function otros(): Builder
    {
        $puesto = $this->elemento();

        return parent::otros()->where('municipio_id', $puesto instanceof Puesto ? $puesto->municipio_id : null);
    }
}
