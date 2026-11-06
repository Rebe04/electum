<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Consultas\AceptarRevision;
use App\Actions\Consultas\DescartarRevision;
use App\Models\Consulta;
use App\Models\ConsultaRevision;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Aceptar o descartar respuestas por revisar de una consulta (RF-CON-13). */
final class RevisionConsultaController extends Controller
{
    public function aceptar(Request $request, Consulta $consulta, ConsultaRevision $revision, AceptarRevision $aceptar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $aceptar->handle($quien, $consulta, $revision);

        return $this->conAviso(__('consultas.revision.aceptada'));
    }

    public function destroy(Request $request, Consulta $consulta, ConsultaRevision $revision, DescartarRevision $descartar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        /** @var array{motivo: string} $datos */
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:200']], [], ['motivo' => __('consultas.revision.campo_motivo')]);
        $descartar->handle($quien, $consulta, $revision, trim($datos['motivo']));

        return $this->conAviso(__('consultas.revision.descartada'));
    }

    private function conAviso(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => $mensaje]);

        return back();
    }
}
