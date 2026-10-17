<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Usuario;
use Illuminate\Auth\Access\Response;

/**
 * Acciones sobre una cuenta desde Usuarios (RF-USU-05…07, RN-03, RN-05, RN-20).
 *
 * Los testigos se gestionan en su módulo y el usuario de soporte está oculto: aquí no existen
 * (404), tampoco para el propio soporte. Un administrador no modifica a otro administrador; eso solo lo hace el soporte.
 */
final class UsuarioPolicy
{
    /** RF-USU-05: editar (solo admin). */
    public function update(Usuario $quien, Usuario $usuario): Response
    {
        if ($oculto = $this->oculto($usuario)) {
            return $oculto;
        }

        if ($quien->rol !== Rol::Admin) {
            return Response::deny();
        }

        return $this->otroAdmin($quien, $usuario) ? Response::deny() : Response::allow();
    }

    /** RF-USU-06: admin a cualquiera menos a sí mismo; coordinador solo a sus líderes. */
    public function restablecerClave(Usuario $quien, Usuario $usuario): Response
    {
        if ($oculto = $this->oculto($usuario)) {
            return $oculto;
        }

        if ($quien->rol === Rol::Coordinador) {
            return $usuario->rol === Rol::Lider && $usuario->coordinador_id === $quien->id
                ? Response::allow()
                : Response::denyAsNotFound();
        }

        if ($quien->rol !== Rol::Admin || $quien->is($usuario)) {
            return Response::deny();
        }

        return $this->otroAdmin($quien, $usuario) ? Response::deny() : Response::allow();
    }

    /** RF-USU-07: cerrar las sesiones (solo admin; las propias de otros dispositivos también). */
    public function cerrarSesiones(Usuario $quien, Usuario $usuario): Response
    {
        return $this->update($quien, $usuario);
    }

    /**
     * Testigos (módulo propio) y el soporte, también para sí mismo (se gestiona por consola,
     * RF-AUT-10): no existen aquí.
     */
    private function oculto(Usuario $usuario): ?Response
    {
        if ($usuario->rol === Rol::Testigo || $usuario->soporte) {
            return Response::denyAsNotFound();
        }

        return null;
    }

    /** RN-20: otro administrador solo lo modifica el soporte. */
    private function otroAdmin(Usuario $quien, Usuario $usuario): bool
    {
        return $usuario->rol === Rol::Admin && ! $quien->is($usuario) && ! $quien->soporte;
    }
}
