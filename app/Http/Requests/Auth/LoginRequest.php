<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\Usuario;
use App\Support\Normalizador;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Ingreso (RF-AUT-01). El límite por conexión lo aplica la ruta (`throttle:login-ip`);
 * aquí va el bloqueo por cuenta: MAX_INTENTOS fallos dentro de SEGUNDOS_BLOQUEO bloquean
 * la cuenta SEGUNDOS_BLOQUEO segundos contados desde el fallo que la bloquea.
 */
final class LoginRequest extends FormRequest
{
    public const MAX_INTENTOS = 5;

    public const SEGUNDOS_BLOQUEO = 900;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'usuario' => ['required', 'string', 'max:60'],
            'password' => ['required', 'string'],
        ];
    }

    /** Clave del contador de fallos de la cuenta (misma normalización que la búsqueda). */
    public static function claveLimite(string $usuario): string
    {
        return 'login:cuenta:'.Normalizador::usuario($usuario);
    }

    /** Clave del bloqueo de la cuenta: existe durante SEGUNDOS_BLOQUEO desde el fallo que la bloquea. */
    public static function claveBloqueo(string $usuario): string
    {
        return 'login:bloqueo:'.Normalizador::usuario($usuario);
    }

    /** ¿La cuenta está bloqueada por intentos fallidos? (chip "Bloqueado" de RF-USU-02). */
    public static function bloqueada(string $usuario): bool
    {
        return RateLimiter::tooManyAttempts(self::claveBloqueo($usuario), 1);
    }

    /** Quita el bloqueo y reinicia el contador (restablecer contraseña). */
    public static function desbloquear(string $usuario): void
    {
        RateLimiter::clear(self::claveBloqueo($usuario));
        RateLimiter::clear(self::claveLimite($usuario));
    }

    /** Minutos que se muestran en el aviso de bloqueo: hacia arriba y nunca 0. */
    public static function minutosRestantes(int $segundos): int
    {
        return max(1, (int) ceil($segundos / 60));
    }

    /**
     * La cuenta bloqueada se rechaza antes de verificar la contraseña. Lockout se dispara
     * solo cuando empieza el bloqueo, no en los intentos posteriores.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $usuario = $this->string('usuario')->toString();
        $bloqueo = self::claveBloqueo($usuario);

        if (RateLimiter::tooManyAttempts($bloqueo, 1)) {
            $minutos = self::minutosRestantes(RateLimiter::availableIn($bloqueo));

            throw ValidationException::withMessages([
                'usuario' => trans_choice('auth.throttle', $minutos, ['minutes' => $minutos]),
            ]);
        }

        // Las cuentas desactivadas las excluye el provider `usuarios_activos`.
        $credenciales = [
            'usuario' => $this->buscarCuenta(...),
            'password' => $this->string('password')->toString(),
        ];

        if (! Auth::attempt($credenciales)) {
            // Exactamente el fallo que alcanza el máximo empieza el bloqueo: un bloqueo, un Lockout.
            if (RateLimiter::hit(self::claveLimite($usuario), self::SEGUNDOS_BLOQUEO) === self::MAX_INTENTOS) {
                RateLimiter::clear(self::claveLimite($usuario));
                RateLimiter::hit($bloqueo, self::SEGUNDOS_BLOQUEO);
                event(new Lockout($this));
            }

            throw ValidationException::withMessages(['usuario' => __('auth.failed')]);
        }

        RateLimiter::clear(self::claveLimite($usuario));
    }

    /**
     * Condición de búsqueda de la cuenta para Auth::attempt (sin distinguir mayúsculas).
     *
     * @param  Builder<Usuario>  $query
     */
    private function buscarCuenta(Builder $query): void
    {
        $query->porUsuario($this->string('usuario')->toString());
    }
}
