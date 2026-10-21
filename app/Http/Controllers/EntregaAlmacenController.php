<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Almacen\BuscarPersona;
use App\Actions\Almacen\RegistrarMovimiento;
use App\Enums\TipoMovimiento;
use App\Http\Controllers\Concerns\BuscaPersonaAlmacen;
use App\Http\Requests\Almacen\GuardarEntregaRequest;
use App\Models\Barrio;
use App\Models\Insumo;
use App\Models\Municipio;
use App\Models\Usuario;
use App\Queries\Tenencias;
use App\Support\Colacion;
use App\Support\FechaLocal;
use App\Support\MunicipioPredeterminado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EntregaAlmacenController extends Controller
{
    use BuscaPersonaAlmacen;

    /** RF-ALM-05, RF-ALM-06: entregar; `?cedula=` busca a la persona (auditado, con límite). */
    public function create(Request $request, BuscarPersona $buscar, Tenencias $tenencias): Response|RedirectResponse
    {
        $persona = $this->personaBuscada($request, $buscar, $tenencias);

        if ($persona instanceof RedirectResponse) {
            return $persona;
        }

        return Inertia::render('Almacen/Entrega', [
            'insumos' => Insumo::query()->activos()->alfabetico()->get(['id', 'nombre', 'unidad', 'existencia']),
            'hoy' => FechaLocal::hoy(),
            'persona' => $persona,
            // Para escribir el lugar de una persona externa (RF-REF-02).
            'barrios' => Barrio::query()->activos()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'municipio_id']),
            'municipio_predeterminado' => MunicipioPredeterminado::id(),
            'municipios' => Inertia::defer(fn () => Municipio::query()->alfabetico()->get(['id', 'departamento', 'nombre']))->once(),
        ]);
    }

    public function store(GuardarEntregaRequest $request, RegistrarMovimiento $registrar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $registrar->handle($quien, TipoMovimiento::Entrega, $request->datos(), $request->persona());
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('almacen.entrega_registrada')]);

        return to_route('almacen.entregas.create');
    }
}
