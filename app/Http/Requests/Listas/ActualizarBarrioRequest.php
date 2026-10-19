<?php

declare(strict_types=1);

namespace App\Http\Requests\Listas;

use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use Illuminate\Database\Eloquent\Builder;

/** Edición de un barrio o vereda (RF-LIS-03): como los puestos, el nombre es único en su municipio. */
final class ActualizarBarrioRequest extends ActualizarElementoRequest
{
    /** @return Builder<covariant Puesto|Barrio|Responsabilidad|Candidato> */
    protected function otros(): Builder
    {
        $barrio = $this->elemento();

        return parent::otros()->where('municipio_id', $barrio instanceof Barrio ? $barrio->municipio_id : null);
    }
}
