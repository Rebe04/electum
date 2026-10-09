<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Auditoria;
use App\Services\Acceso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class SesionController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'mensaje' => $request->session()->get('mensaje'),
        ]);
    }

    /** RF-AUT-01 (routes/usuarios.js:47). */
    public function store(LoginRequest $request): RedirectResponse
    {
        $usuario = Acceso::ingresar($request->usuarioTexto(), $request->clave(), $request->ip());

        Auth::login($usuario);
        $request->session()->regenerate();
        $request->session()->put('login_en', now()->getTimestamp());

        Auditoria::registrar($usuario, 'inicio_sesion', null, $request->ip());

        return to_route($usuario->cambiar_clave ? 'clave.edit' : 'inicio');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auditoria::registrar($request->user(), 'cierre_sesion', null, $request->ip());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory(); // el botón Atrás no muestra páginas de la sesión cerrada

        return redirect()->route('login');
    }
}
