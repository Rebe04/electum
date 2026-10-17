<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Fichas\GuardarFicha;
use App\Http\Requests\Fichas\ActualizarFichaRequest;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class FichaController extends Controller
{
    /** RF-FIC-03: guardar la ficha (el alcance lo revisa UsuarioPolicy::verFicha en la ruta). */
    public function update(ActualizarFichaRequest $request, Usuario $usuario, GuardarFicha $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $guardar->handle($quien, $usuario, $request->datos());
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('usuarios.ficha.guardada')]);

        return back();
    }
}
