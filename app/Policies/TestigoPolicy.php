<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Auth\Access\Response;

/**
 * Testigos electorales (RF-TES-03…07). El rol lo filtran los gates de las rutas; aquí el alcance
 * (RN-04): el admin, todos; el coordinador, los que registró. Fuera de él, el testigo no existe.
 */
final class TestigoPolicy
{
    public function gestionar(Usuario $quien, Testigo $testigo): Response
    {
        return $quien->rol === Rol::Admin || ($quien->rol === Rol::Coordinador && $testigo->registrado_por === $quien->id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
