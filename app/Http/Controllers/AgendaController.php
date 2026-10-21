<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Agenda\GuardarEvento;
use App\Enums\Rol;
use App\Http\Requests\Agenda\GuardarEventoRequest;
use App\Models\AgendaEvento;
use App\Models\Ajuste;
use App\Models\Usuario;
use App\Queries\SemanaAgenda;
use App\Support\FechaLocal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class AgendaController extends Controller
{
    /**
     * RF-AGE-02: la semana pedida (`?semana=`), de lunes a domingo, y el mes (`?mes=`, por defecto
     * el de ese día) para la cuadrícula (`?vista=mes`, en el PC) y los puntos del celular. Ver no
     * se audita.
     */
    public function index(Request $request, SemanaAgenda $semana): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $lunes = SemanaAgenda::lunes($request->query('semana'));
        $puede = fn (string $gate): bool => Gate::forUser($quien)->allows($gate);

        return Inertia::render('Agenda/Index', [
            'vista' => $request->query('vista') === 'mes' ? 'mes' : 'semana',
            'lunes' => $lunes->toDateString(),
            'hoy' => FechaLocal::hoy(),
            'eventos' => $semana->eventos($lunes),
            'calendario' => $semana->calendario(SemanaAgenda::mes($request->query('mes'), $request->query('semana'))),
            'responsables' => fn () => $puede('gestionar-agenda')
                ? Usuario::query()->whereIn('rol', [Rol::Lider->value, Rol::Coordinador->value])->where('activo', true)->where('soporte', false)
                    ->orderByRaw('lower(codigo)')->get(['id', 'codigo', 'nombre'])
                : [],
            'puede' => [
                'gestionar' => $puede('gestionar-agenda'),
                'informe' => $puede('informe-agenda'),
                'ajustes' => $puede('administrar'),
            ],
            'recordatorios' => $puede('administrar') ? Ajuste::recordatoriosAgenda() : null,
        ]);
    }

    public function store(GuardarEventoRequest $request, GuardarEvento $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $evento = $guardar->handle($quien, null, $request->datos(), $request->horario(), $request->confirmaCruce());
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('agenda.creado')]);

        // A la semana del evento, para verlo.
        return to_route('agenda.index', ['semana' => $evento->inicio->setTimezone(FechaLocal::zona())->toDateString()]);
    }

    public function update(GuardarEventoRequest $request, AgendaEvento $evento, GuardarEvento $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $guardar->handle($quien, $evento, $request->datos(), null, false);
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('agenda.actualizado')]);

        return back();
    }
}
