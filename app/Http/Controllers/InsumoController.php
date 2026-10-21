<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Almacen\GuardarInsumo;
use App\Http\Requests\Almacen\GuardarInsumoRequest;
use App\Models\Insumo;
use App\Models\Usuario;
use App\Queries\Existencias;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class InsumoController extends Controller
{
    /** RF-ALM-03: todos los insumos, también los inactivos (admin). */
    public function index(Existencias $existencias): Response
    {
        return Inertia::render('Almacen/Insumos', ['insumos' => $existencias->filas(todos: true)]);
    }

    public function store(GuardarInsumoRequest $request, GuardarInsumo $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $guardar->handle($quien, null, $request->datos());
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('almacen.insumos.creado')]);

        return back();
    }

    public function update(GuardarInsumoRequest $request, Insumo $insumo, GuardarInsumo $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $guardar->handle($quien, $insumo, $request->datos());
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('almacen.insumos.actualizado')]);

        return back();
    }
}
