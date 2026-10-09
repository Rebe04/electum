<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Sesiones;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Duración máxima de la sesión desde el ingreso: SESION_DIAS_MAXIMO (auth.js:85).
 *
 * Falla cerrado: una sesión autenticada sin `login_en` (que SesionController@store
 * siempre guarda) se termina. Solo en pruebas (`actingAs`) se inicializa con la hora actual.
 */
final class LimiteSesion
{
    public function handle(Request $request, Closure $next): Response
    {
        $inicio = $request->session()->get('login_en');

        if (! is_int($inicio)) {
            if (! app()->runningUnitTests()) {
                Sesiones::terminar($request);
            }

            $inicio = now()->getTimestamp();
            $request->session()->put('login_en', $inicio);
        }

        if (now()->getTimestamp() - $inicio > (int) config('campana.sesion_dias_maximo') * 86400) {
            Sesiones::terminar($request);
        }

        return $next($request);
    }
}
