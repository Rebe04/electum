<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Consultas\AnularRespuestas;
use App\Actions\Consultas\RestaurarRespuesta;
use App\Http\Requests\Consultas\AnularRespuestasRequest;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Anular y restaurar respuestas de una consulta (RF-CON-07). */
final class AnulacionConsultaController extends Controller
{
    public function store(AnularRespuestasRequest $request, Consulta $consulta, AnularRespuestas $anular): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $anular->handle($quien, $consulta, $request->ids(), $request->string('motivo')->toString());

        return $this->conAviso(__('consultas.anulacion.anuladas'));
    }

    /** La respuesta se busca dentro de la consulta: de otra consulta es 404. */
    public function destroy(Request $request, Consulta $consulta, ConsultaRespuesta $respuesta, RestaurarRespuesta $restaurar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $restaurar->handle($quien, $consulta, $respuesta);

        return $this->conAviso(__('consultas.anulacion.restaurada'));
    }

    private function conAviso(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => $mensaje]);

        return back();
    }
}
