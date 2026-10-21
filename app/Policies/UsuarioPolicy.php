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

    /**
     * RF-USU-07: cerrar las sesiones (solo admin; las propias de otros dispositivos también). Desde
     * el 2026-10-20 también las de otro administrador (decisión del dueño).
     */
    public function cerrarSesiones(Usuario $quien, Usuario $usuario): Response
    {
        if ($oculto = $this->oculto($usuario)) {
            return $oculto;
        }

        return $quien->rol === Rol::Admin ? Response::allow() : Response::deny();
    }

    /**
     * RF-USU-09: un admin activa o desactiva a otro administrador sin poder editarlo (RN-20). A los
     * demás roles se los desactiva desde Editar, y nadie se desactiva a sí mismo.
     */
    public function cambiarEstado(Usuario $quien, Usuario $usuario): Response
    {
        if ($oculto = $this->oculto($usuario)) {
            return $oculto;
        }

        return $quien->rol === Rol::Admin && $usuario->rol === Rol::Admin && ! $quien->is($usuario)
            ? Response::allow()
            : Response::deny();
    }

    /**
     * RF-FIC-01: el admin y el candidato (solo lectura: sus escrituras las cierran la ruta y
     * `solo.lectura`), fichas de líderes y coordinadores; el coordinador, solo de sus líderes. Fuera
     * de ese alcance la ficha no existe. El rol lo filtra la ruta.
     */
    public function verFicha(Usuario $quien, Usuario $usuario): Response
    {
        $conFicha = ! $usuario->soporte && match ($quien->rol) {
            Rol::Admin, Rol::Candidato => in_array($usuario->rol, [Rol::Lider, Rol::Coordinador], true),
            Rol::Coordinador => $usuario->rol === Rol::Lider && $usuario->coordinador_id === $quien->id,
            default => false,
        };

        return $conFicha ? Response::allow() : Response::denyAsNotFound();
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
