<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Almacen\BuscarPersona;
use App\Actions\Almacen\RegistrarMovimiento;
use App\Enums\TipoMovimiento;
use App\Http\Controllers\Concerns\BuscaPersonaAlmacen;
use App\Http\Requests\Almacen\GuardarDevolucionRequest;
use App\Models\Usuario;
use App\Queries\Tenencias;
use App\Support\Almacen\BusquedaPersona;
use App\Support\FechaLocal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class DevolucionAlmacenController extends Controller
{
    use BuscaPersonaAlmacen;

    /** RF-ALM-05, RF-ALM-06: recibir una devolución de quien tiene insumos en su poder. */
    public function create(Request $request, BuscarPersona $buscar, Tenencias $tenencias): Response
    {
        $persona = $this->personaBuscada($request, BusquedaPersona::DEVOLUCION, $buscar, $tenencias);

        return Inertia::render('Almacen/Devolucion', [
            'hoy' => FechaLocal::hoy(),
            'persona' => $persona,
        ]);
    }

    public function store(GuardarDevolucionRequest $request, RegistrarMovimiento $registrar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        try {
            $registrar->handle($quien, TipoMovimiento::Devolucion, $request->datos(), $request->persona());
        } catch (ValidationException $e) {
            // Sin existencias suficientes: vuelve a la pantalla con la persona buscada.
            throw $e->redirectTo(BusquedaPersona::url($request->session(), BusquedaPersona::DEVOLUCION));
        }

        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('almacen.devolucion_registrada')]);
        BusquedaPersona::olvidar($request->session());

        return to_route('almacen.devoluciones.create');
    }
}
