<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Almacen\RegistrarMovimiento;
use App\Enums\TipoMovimiento;
use App\Http\Requests\Almacen\GuardarEntradaRequest;
use App\Models\Insumo;
use App\Models\Usuario;
use App\Support\FechaLocal;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class EntradaAlmacenController extends Controller
{
    /** RF-ALM-04: formulario de entrada con los insumos activos. */
    public function create(): Response
    {
        return Inertia::render('Almacen/Entrada', [
            'insumos' => Insumo::query()->activos()->alfabetico()->get(['id', 'nombre', 'unidad', 'existencia']),
            'hoy' => FechaLocal::hoy(),
        ]);
    }

    public function store(GuardarEntradaRequest $request, RegistrarMovimiento $registrar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $registrar->handle($quien, TipoMovimiento::Entrada, $request->datos(), null);
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('almacen.entrada_registrada')]);

        return back();
    }
}
