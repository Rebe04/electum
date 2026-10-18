<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Consultas\GuardarAsignaciones;
use App\Http\Requests\Consultas\GuardarAsignacionesRequest;
use App\Models\Consulta;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Barrios y metas de una consulta (RF-CON-05): guardar reemplaza todas las asignaciones. */
final class AsignacionConsultaController extends Controller
{
    public function __invoke(GuardarAsignacionesRequest $request, Consulta $consulta, GuardarAsignaciones $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $asignaciones = $request->asignaciones();
        $guardar->handle($quien, $consulta, $asignaciones);
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('consultas.asignaciones.guardadas', ['n' => count($asignaciones)])]);

        return back();
    }
}
