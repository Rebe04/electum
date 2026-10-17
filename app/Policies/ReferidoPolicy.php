<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Auth\Access\Response;

/**
 * Acciones sobre un referido (RF-REF-06…09). El rol lo filtran los gates de cada grupo de rutas
 * (`registrar`, `supervisar`, `administrar`); aquí solo se mira el alcance (RN-02): un registro
 * fuera de él no existe (404).
 */
final class ReferidoPolicy
{
    public function update(Usuario $quien, Referido $referido): Response
    {
        return Referido::query()->visiblePara($quien)->whereKey($referido->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function descartar(Usuario $quien, Referido $referido): Response
    {
        return $this->update($quien, $referido);
    }

    public function restaurar(Usuario $quien, Referido $referido): Response
    {
        return $this->update($quien, $referido);
    }

    public function delete(Usuario $quien, Referido $referido): Response
    {
        return $this->update($quien, $referido);
    }
}
