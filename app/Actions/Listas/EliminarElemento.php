<?php

declare(strict_types=1);

namespace App\Actions\Listas;

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use Illuminate\Validation\ValidationException;

/**
 * Elimina un elemento de un catálogo que nadie usa (RF-LIS-04). Si algún registro lo usa no
 * cambia nada y responde con un error de validación que aconseja desactivarlo; las claves
 * foráneas de doc 04 respaldan la regla.
 */
final class EliminarElemento
{
    /** @throws ValidationException si está en uso */
    public function handle(Puesto|Barrio|Responsabilidad $elemento): void
    {
        if ($elemento->enUso()) {
            throw ValidationException::withMessages([
                'nombre' => __('listas.en_uso', ['nombre' => $elemento->nombre]),
            ]);
        }

        $elemento->delete();
    }
}
