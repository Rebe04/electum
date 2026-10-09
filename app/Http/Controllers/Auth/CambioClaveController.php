<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CambioClaveRequest;
use App\Models\Usuario;
use App\Services\Acceso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CambioClaveController extends Controller
{
    /** Pantalla obligatoria "Cambiar contraseña" (RF-AUT-04, app.js:218). */
    public function edit(Request $request): Response|RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return $usuario->cambiar_clave ? Inertia::render('auth/cambiar-clave') : to_route('inicio');
    }

    /** RF-AUT-05. */
    public function update(CambioClaveRequest $request): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $obligatorio = $usuario->cambiar_clave;

        Acceso::cambiarClave($usuario, $request->actual(), $request->nueva(), $request->session()->getId(), $request->ip());

        return ($obligatorio ? to_route('inicio') : back())->with('exito', 'Contraseña actualizada');
    }
}
