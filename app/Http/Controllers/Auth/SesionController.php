<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** Ingreso y salida (RF-AUT-01, RF-AUT-03). La auditoría la hace App\Listeners\AuditarAcceso. */
class SesionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        // Como el starter kit; Auth::attempt ya regeneró el id y el token CSRF, esto lo repite sin efecto.
        $request->session()->regenerate();

        // Siempre al inicio, sin URL pretendida (RF-AUT-01: primera vista del menú del rol).
        return to_route('inicio');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        return to_route('login');
    }
}
