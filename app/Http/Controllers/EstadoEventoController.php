<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Agenda\CancelarEvento;
use App\Actions\Agenda\CerrarEvento;
use App\Actions\Agenda\ReprogramarEvento;
use App\Http\Requests\Agenda\ReprogramarEventoRequest;
use App\Models\AgendaEvento;
use App\Models\Usuario;
use App\Support\FechaLocal;
use App\Support\Normalizador;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

final class EstadoEventoController extends Controller
{
    /** RF-AGE-04. */
    public function reprogramar(ReprogramarEventoRequest $request, AgendaEvento $evento, ReprogramarEvento $reprogramar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $horario = $request->horario();
        $reprogramar->handle($quien, $evento, $horario, $request->confirmaCruce());
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('agenda.reprogramado')]);

        return to_route('agenda.index', ['semana' => $horario['inicio']->setTimezone(FechaLocal::zona())->toDateString()]);
    }

    /** RF-AGE-05: realizado, con los asistentes reales escritos a mano. */
    public function realizado(Request $request, AgendaEvento $evento, CerrarEvento $cerrar): RedirectResponse
    {
        $request->validate(['asistentes_reales' => ['required', 'integer', 'min:0', 'max:100000']]);
        /** @var Usuario $quien */
        $quien = $request->user();
        $cerrar->handle($quien, $evento, $request->integer('asistentes_reales'));
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('agenda.cerrado')]);

        return back();
    }

    /** RF-AGE-05: cancelar con motivo. */
    public function cancelar(Request $request, AgendaEvento $evento, CancelarEvento $cancelar): RedirectResponse
    {
        $request->merge(['motivo' => Str::squish(Normalizador::cadena($request->input('motivo')))]);
        $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:200']]);
        /** @var Usuario $quien */
        $quien = $request->user();
        $cancelar->handle($quien, $evento, (string) $request->input('motivo'));
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('agenda.cancelado')]);

        return back();
    }
}
