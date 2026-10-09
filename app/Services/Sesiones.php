<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\Respuestas;
use App\Models\Usuario;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Sesiones en la tabla `sessions` (ADR-08; auth.js:130-144).
 */
final class Sesiones
{
    /** Cierra las sesiones del usuario en todos sus dispositivos, salvo $exceptoId (auth.js:135). */
    public static function cerrarDe(Usuario $usuario, ?string $exceptoId = null): int
    {
        return DB::table((string) config('session.table'))
            ->where('user_id', $usuario->id)
            ->when($exceptoId !== null, fn ($q) => $q->where('id', '<>', $exceptoId))
            ->delete();
    }

    /** Cierra la sesión actual y responde "Su sesión terminó. Ingrese de nuevo." (RF-AUT-02). */
    public static function terminar(Request $request): never
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory(); // descarta el historial cifrado de la sesión terminada

        throw new AuthenticationException(Respuestas::SESION_TERMINADA);
    }

    /** Limpieza periódica de sesiones vencidas por inactividad (auth.js:139). */
    public static function limpiarVencidas(): int
    {
        $limite = now()->subMinutes((int) config('session.lifetime'))->getTimestamp();

        return DB::table((string) config('session.table'))->where('last_activity', '<', $limite)->delete();
    }
}
