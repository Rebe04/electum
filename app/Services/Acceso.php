<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ErrorNegocio;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Ingreso y cambio de contraseña (port de server/auth.js y routes/usuarios.js:69).
 */
final class Acceso
{
    public const MAX_INTENTOS = 5;

    public const MINUTOS_BLOQUEO = 15;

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
            Hash::check($clave, Cache::rememberForever(
                'acceso.hash_relleno.'.md5((string) json_encode(config('hashing'))),
                fn () => Hash::make(Str::random(32)),
            ));
            Auditoria::registrar(null, 'login_fallido', 'usuario: '.mb_substr($usuarioTexto, 0, 60), $ip);

            throw new ErrorNegocio('Usuario o contraseña incorrectos.', 401);
        }

        if ($usuario->bloqueado_hasta !== null && $usuario->bloqueado_hasta->isFuture()) {
            throw new ErrorNegocio('La cuenta está bloqueada temporalmente por intentos fallidos. Intente más tarde.', 429);
        }

        if (! Hash::check($clave, $usuario->password)) {
            // Incremento atómico: intentos paralelos no se subcuentan.
            /** @var object{intentos_fallidos: int} $fila */
            $fila = DB::selectOne(
                'UPDATE usuarios SET intentos_fallidos = intentos_fallidos + 1 WHERE id = ? RETURNING intentos_fallidos',
                [$usuario->id],
            );
            $bloquear = (int) $fila->intentos_fallidos >= self::MAX_INTENTOS;

            if ($bloquear) {
                $usuario->forceFill([
                    'intentos_fallidos' => 0,
                    'bloqueado_hasta' => now()->addMinutes(self::MINUTOS_BLOQUEO),
                ])->save();
            }

            Auditoria::registrar($usuario, $bloquear ? 'cuenta_bloqueada' : 'login_fallido', null, $ip);

            throw new ErrorNegocio($bloquear
                ? 'Demasiados intentos. La cuenta quedó bloqueada '.self::MINUTOS_BLOQUEO.' minutos.'
                : 'Usuario o contraseña incorrectos.', 401);
        }

        $usuario->forceFill([
            'intentos_fallidos' => 0,
            'bloqueado_hasta' => null,
            'ultimo_acceso' => now(),
        ]);

        // Parámetros de Argon2id cambiados: el cast `hashed` vuelve a calcular el hash.
        if (Hash::needsRehash($usuario->password)) {
            $usuario->password = $clave;
        }

        $usuario->save();

        return $usuario;
    }
}
