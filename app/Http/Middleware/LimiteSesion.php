<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Duración máxima de la sesión desde el ingreso: SESION_DIAS_MAXIMO (RF-AUT-02).
 *
 * `login_en` lo guarda App\Listeners\AuditarAcceso al ingresar. Falla cerrado: una sesión
 * autenticada sin esa hora también se termina.
 */
final class LimiteSesion
{
    /** @throws AuthenticationException */
    public function handle(Request $request, Closure $next): Response
    {
        $inicio = $request->session()->get('login_en');
        $maximo = (int) config('campana.sesion_dias_maximo') * 86400;

        if (! is_int($inicio) || now()->getTimestamp() - $inicio > $maximo) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw new AuthenticationException;
        }

        return $next($request);
    }
}
