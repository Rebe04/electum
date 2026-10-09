<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ErrorNegocio;
use App\Exceptions\Respuestas;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * rol:admin,coordinador (doc 05 §1; index.js:217-218).
 * Página no permitida ⇒ al inicio (la SPA cambiaba a la primera vista del menú);
 * JSON, mutación o descarga pedida por fetch ⇒ 403.
 */
final class VerificarRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario && in_array($usuario->rol->value, $roles, true)) {
            return $next($request);
        }

        $esPagina = in_array($request->getMethod(), ['GET', 'HEAD'], true)
            && ($request->hasHeader('X-Inertia') || str_contains((string) $request->header('Accept'), 'text/html'));

        if ($esPagina) {
            return redirect('/');
        }

        throw new ErrorNegocio(Respuestas::SIN_PERMISO, 403);
    }
}
