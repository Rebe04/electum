<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Auth\Access\Response;

/**
 * Acciones sobre un referido (RF-REF-06…09) y sobre un cruce (RF-DUP-02). El rol lo filtran los gates de cada grupo de rutas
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

    /**
     * RF-DUP-02: un cruce se resuelve solo si todos sus registros activos están en el alcance. Si
     * ninguno lo está, el cruce no existe para quien pregunta; si la cédula ya no tiene activos,
     * se deja pasar para que la validación diga que el cruce ya no existe.
     */
    public function resolverCruce(Usuario $quien, string $cedula): Response
    {
        $activos = Referido::query()->activos()->where('cedula', $cedula);
        $total = (clone $activos)->count();
        $enAlcance = $activos->visiblePara($quien)->count();

        return match (true) {
            $enAlcance === $total => Response::allow(),
            $enAlcance === 0 => Response::denyAsNotFound(),
            default => Response::deny(__('duplicados.otro_coordinador')),
        };
    }
}
