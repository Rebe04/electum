<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Usuario;
use App\Services\Sesiones;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** La sesión es inválida si el usuario quedó inactivo (auth.js:77, "AND u.activo = 1"). */
final class UsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario && ! $usuario->activo) {
            Sesiones::terminar($request);
        }

        return $next($request);
    }
}
