<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErrorNegocio;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Ingreso y cambio de contraseña (port de server/auth.js y routes/usuarios.js:69).
 */
final class Acceso
{
    public const MAX_INTENTOS = 5;

    public const MINUTOS_BLOQUEO = 15;

    private static ?string $hashRelleno = null;

    /**
     * auth.js:102 — el límite por IP lo aplica el middleware throttle:login-ip.
     *
     * @throws ErrorNegocio
     */
    public static function ingresar(string $usuarioTexto, string $clave, ?string $ip): Usuario
    {
        $usuario = Usuario::query()->porUsuario($usuarioTexto)->activos()->first();

        if ($usuario === null) {
            // Hash de relleno para igualar tiempos cuando el usuario no existe (auth.js:30).
            Hash::check($clave, self::$hashRelleno ??= Hash::make(Str::random(16)));
            Auditoria::registrar(null, 'login_fallido', 'usuario: '.mb_substr($usuarioTexto, 0, 60), $ip);

            throw new ErrorNegocio('Usuario o contraseña incorrectos.', 401);
        }

        if ($usuario->bloqueado_hasta !== null && $usuario->bloqueado_hasta->isFuture()) {
            throw new ErrorNegocio('La cuenta está bloqueada temporalmente por intentos fallidos. Intente más tarde.', 429);
        }

        if (! Hash::check($clave, $usuario->password)) {
            $intentos = $usuario->intentos_fallidos + 1;
            $bloquear = $intentos >= self::MAX_INTENTOS;

            $usuario->forceFill([
                'intentos_fallidos' => $bloquear ? 0 : $intentos,
                'bloqueado_hasta' => $bloquear ? now()->addMinutes(self::MINUTOS_BLOQUEO) : null,
            ])->save();

            Auditoria::registrar($usuario, $bloquear ? 'cuenta_bloqueada' : 'login_fallido', null, $ip);

            throw new ErrorNegocio($bloquear
                ? 'Demasiados intentos. La cuenta quedó bloqueada '.self::MINUTOS_BLOQUEO.' minutos.'
                : 'Usuario o contraseña incorrectos.', 401);
        }

        $usuario->forceFill([
            'intentos_fallidos' => 0,
            'bloqueado_hasta' => null,
            'ultimo_acceso' => now(),
        ])->save();

        return $usuario;
    }
}
