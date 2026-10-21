<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Rol;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RN-23, RF-CAN-03: el candidato no cambia nada. Cualquier petición suya que no sea de lectura se
 * rechaza (403), salvo salir, cambiar su contraseña y su correo y recordatorios. Es la segunda
 * barrera: las acciones ya exigen gates que el candidato no tiene.
 */
final class SoloLectura
{
    /** Rutas que el candidato sí puede enviar. */
    public const array PERMITIDAS = ['logout', 'clave.update', 'cuenta.recordatorios'];

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $quien = $request->user();

        if ($quien instanceof Usuario && $quien->rol === Rol::Candidato
            && ! $request->isMethodSafe()
            && ! in_array($request->route()?->getName(), self::PERMITIDAS, true)) {
            abort(403);
        }

        return $next($request);
    }
}
