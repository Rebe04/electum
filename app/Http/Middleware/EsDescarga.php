<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marca una ruta de descarga (Excel, plantilla): IniciarSesion no la guarda como "página anterior",
 * así `back()` sigue volviendo a la pantalla desde la que se descargó. No hace nada más.
 */
final class EsDescarga
{
    public const string ALIAS = 'descarga';

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
