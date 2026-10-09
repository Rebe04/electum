<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Events\ClaveCambiada;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasswordUpdateRequest;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CambioClaveController extends Controller
{
    /** Pantalla "Cambiar contraseña" del cambio obligatorio (RF-AUT-04). */
    public function edit(Request $request): Response|RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return $usuario->cambiar_clave ? Inertia::render('auth/cambiar-clave') : to_route('inicio');
    }

    /**
     * Cambio de la propia contraseña (RF-AUT-05). Las demás sesiones del usuario las cierra
     * AuthenticateSession en su siguiente petición (el hash guardado en ellas ya no coincide);
     * esta sesión sigue abierta porque el middleware guarda el hash nuevo al responder.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $obligatorio = $usuario->cambiar_clave;

        $usuario->update(['password' => $request->validated('password'), 'cambiar_clave' => false]);

        event(new ClaveCambiada($usuario));

        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('Password updated.')]);

        return $obligatorio ? to_route('inicio') : back();
    }
}
