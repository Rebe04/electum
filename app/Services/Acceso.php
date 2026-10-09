<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErrorNegocio;
use App\Models\Auditoria;
use App\Models\Usuario;
use App\Rules\ClaveSegura;
use Illuminate\Support\Facades\Hash;

/**
 * Cambio de contraseña. El ingreso está en App\Http\Requests\Auth\LoginRequest.
 */
final class Acceso
{
    /**
     * Cambio de contraseña (RF-AUT-05). La Tarea 8 lo reemplaza por PasswordUpdateRequest.
     *
     * @throws ErrorNegocio
     */
    public static function cambiarClave(Usuario $usuario, string $actual, string $nueva, string $sesionActual, ?string $ip): void
    {
        if (! Hash::check($actual, $usuario->password)) {
            throw new ErrorNegocio('La contraseña actual no es correcta.');
        }

        (new ClaveSegura)->validate('nueva', $nueva, function (string $mensaje): never {
            throw new ErrorNegocio($mensaje);
        });

        if ($nueva === $actual) {
            throw new ErrorNegocio('La nueva contraseña debe ser diferente a la actual.');
        }

        $usuario->forceFill(['password' => $nueva, 'cambiar_clave' => false])->save();

        Sesiones::cerrarDe($usuario, $sesionActual);
        Auditoria::registrar($usuario, 'cambio_clave', null, $ip);
    }
}
