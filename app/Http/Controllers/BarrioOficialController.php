<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Listas\CargarBarriosOficiales;
use App\Http\Requests\Listas\CargarBarriosOficialesRequest;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Barrios y veredas oficiales del municipio, tomados de su mapa (RF-LIS-07). */
final class BarrioOficialController extends Controller
{
    public function __invoke(CargarBarriosOficialesRequest $request, CargarBarriosOficiales $cargar): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        Inertia::flash('toast', [
            'tipo' => 'exito',
            'mensaje' => __('listas.oficiales_agregados', $cargar->handle($usuario, ...$request->municipio())),
        ]);

        return back();
    }
}
