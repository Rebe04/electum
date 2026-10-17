<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\Middleware\StartSession;

/**
 * La sesión de Laravel, salvo que una descarga (ruta con `descarga`) no se guarda como página
 * anterior. Con `Referrer-Policy: no-referrer`, `back()` usa esa página: si fuera la descarga, la
 * siguiente acción redirigiría a bajar el archivo otra vez (en un ciclo con Inertia).
 */
final class IniciarSesion extends StartSession
{
    /** @param  Session  $session */
    protected function storeCurrentUrl(Request $request, $session): void
    {
        $ruta = $request->route();

        if ($ruta instanceof Route && in_array(EsDescarga::ALIAS, $ruta->gatherMiddleware(), true)) {
            return;
        }

        parent::storeCurrentUrl($request, $session);
    }
}
