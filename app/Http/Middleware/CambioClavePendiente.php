<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** RF-AUT-04: con contraseña temporal solo se permite cambiarla o salir. */
final class CambioClavePendiente
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario && $usuario->cambiar_clave) {
            if ($request->expectsJson()) {
                abort(403, __('errores.cambiar_clave'));
            }

            return to_route('clave.edit');
        }

        return $next($request);
    }
}
