<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Testigos\DarAccesoTestigo;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class AccesoTestigoController extends Controller
{
    /** RF-TES-06: dar o restablecer el acceso; las credenciales se muestran una sola vez (flash). */
    public function __invoke(Request $request, Testigo $testigo, DarAccesoTestigo $darAcceso): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        ['usuario' => $usuario, 'clave' => $clave] = $darAcceso->handle($quien, $testigo);

        Inertia::flash('credenciales', ['titulo' => __('testigos.acceso_titulo'), 'usuario' => $usuario->usuario, 'clave' => $clave]);

        return back();
    }
}
