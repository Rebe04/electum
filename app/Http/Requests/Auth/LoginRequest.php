<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\Usuario;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ingreso (RF-AUT-01). El límite por conexión lo aplica la ruta (`throttle:login-ip`);
 * aquí va el bloqueo por cuenta: MAX_INTENTOS fallos la bloquean SEGUNDOS_BLOQUEO segundos.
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

    /** Clave del limitador de la cuenta: sin distinguir mayúsculas ni espacios sobrantes. */
    public static function claveLimite(string $usuario): string
    {
        return 'login:cuenta:'.Str::lower(Str::squish($usuario));
    }

    /**
     * La cuenta bloqueada se rechaza antes de verificar la contraseña. Lockout se dispara
     * solo en el fallo que bloquea la cuenta, no en los intentos posteriores.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $clave = self::claveLimite($this->string('usuario')->toString());

        if (RateLimiter::tooManyAttempts($clave, self::MAX_INTENTOS)) {
            throw ValidationException::withMessages([
                'usuario' => __('auth.throttle', ['minutes' => (int) ceil(RateLimiter::availableIn($clave) / 60)]),
            ]);
        }

        // Temporal: la Tarea 8 traslada `activo` al user provider.
        $credenciales = [
            'usuario' => $this->buscarCuenta(...),
            'activo' => true,
            'password' => $this->string('password')->toString(),
        ];

        if (! Auth::attempt($credenciales)) {
            // Exactamente el fallo que alcanza el máximo: un bloqueo, un Lockout.
            if (RateLimiter::hit($clave, self::SEGUNDOS_BLOQUEO) === self::MAX_INTENTOS) {
                event(new Lockout($this));
            }

            throw ValidationException::withMessages(['usuario' => __('auth.failed')]);
        }

        RateLimiter::clear($clave);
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
