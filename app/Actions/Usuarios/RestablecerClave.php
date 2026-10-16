<?php

declare(strict_types=1);

namespace App\Actions\Usuarios;

use App\Events\ClaveRestablecida;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Usuario;

/**
 * Nueva clave temporal (RF-USU-06): cambio obligatorio en el siguiente ingreso, cuenta
 * desbloqueada y sesiones cerradas. La clave se muestra una sola vez.
 */
final class RestablecerClave
{
    public function __construct(
        private readonly GenerarClaveTemporal $generarClave,
        private readonly CerrarSesiones $cerrarSesiones,
    ) {}

    /** @return string la clave temporal */
    public function handle(Usuario $quien, Usuario $usuario): string
    {
        $clave = $this->generarClave->handle();

        $usuario->forceFill(['password' => $clave, 'cambiar_clave' => true])->save();
        LoginRequest::desbloquear($usuario->usuario);
        $this->cerrarSesiones->handle($usuario);

        ClaveRestablecida::dispatch($quien, $usuario);

        return $clave;
    }
}
