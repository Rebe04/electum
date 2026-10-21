<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Events\AgendaAuditada;
use App\Models\Ajuste;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class AjustesAgendaController extends Controller
{
    /** RF-AGE-08: el interruptor de la campaña para los recordatorios por correo (admin). */
    public function __invoke(Request $request): RedirectResponse
    {
        $request->validate(['recordatorios' => ['required', 'boolean']]);
        /** @var Usuario $quien */
        $quien = $request->user();
        $activos = $request->boolean('recordatorios');

        Ajuste::guardar(Ajuste::RECORDATORIOS_AGENDA, $activos);
        AgendaAuditada::dispatch($quien, 'agenda_ajustes', __('agenda.auditoria.ajustes', [
            'estado' => __($activos ? 'agenda.auditoria.activados' : 'agenda.auditoria.desactivados'),
        ]));
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('agenda.ajustes_guardados')]);

        return back();
    }
}
