<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Consultas\ActualizarConsulta;
use App\Actions\Consultas\CambiarEstadoConsulta;
use App\Actions\Consultas\CrearConsulta;
use App\Actions\Consultas\EliminarConsulta;
use App\Enums\EstadoConsulta;
use App\Enums\Rol;
use App\Http\Requests\Consultas\GuardarConsultaRequest;
use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\Usuario;
use App\Queries\TrabajoDeCampo;
use App\Support\Colacion;
use App\Support\FechaLocal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Consultas de intención de voto (RF-CON-02…04), solo el administrador (RN-19). */
final class ConsultaController extends Controller
{
    /** Pestañas de la consulta (RF-CON-02), la primera es la predeterminada. */
    public const array PESTANAS = ['campo', 'resultados', 'mapa', 'metas', 'configuracion'];

    /** RF-CON-02. */
    public function index(): Response
    {
        return Inertia::render('Consultas/Index', [
            'consultas' => Consulta::query()->paraListado()->get()->map(fn (Consulta $c): array => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'estado' => $c->estado->value,
                'recibidas' => $c->recibidas,
                'meta' => (int) $c->meta,
                'encuestadores' => $c->encuestadores,
                'creada' => $this->fecha($c),
            ])->all(),
            'hay_encuestadores' => Usuario::query()->deRol(Rol::Encuestador)->activos()->exists(),
            'iniciales' => [
                'candidatos' => $this->candidatosIniciales(),
                'problemas' => __('consultas.problemas_iniciales'),
            ],
        ]);
    }

    /** RF-CON-03: al crearla, abre "Barrios y metas". */
    public function store(GuardarConsultaRequest $request, CrearConsulta $crear): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $consulta = $crear->handle($quien, $request->datos());
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('consultas.creada')]);

        return to_route('consultas.show', ['consulta' => $consulta, 'pestana' => 'metas']);
    }

    /** RF-CON-02: la consulta con sus pestañas (`?pestana=`). */
    public function show(Request $request, Consulta $consulta, TrabajoDeCampo $campo): Response
    {
        $pestana = $request->query('pestana');
        $pestana = is_string($pestana) && in_array($pestana, self::PESTANAS, true) ? $pestana : self::PESTANAS[0];

        return Inertia::render('Consultas/Show', [
            'pestana' => $pestana,
            'consulta' => [
                'id' => $consulta->id,
                'nombre' => $consulta->nombre,
                'estado' => $consulta->estado->value,
                'candidatos' => $consulta->candidatos,
                'problemas' => $consulta->problemas,
                'candidato_propio' => $consulta->candidato_propio,
                'creada' => $this->fecha($consulta),
                'tiene_respuestas' => $consulta->tieneRespuestas(),
            ],
            'campo' => $pestana === 'campo' ? $campo->calcular($consulta) : null,
            'metas' => $pestana === 'metas' ? $this->metas($consulta) : null,
        ]);
    }

    /** RF-CON-03. */
    public function update(GuardarConsultaRequest $request, Consulta $consulta, ActualizarConsulta $actualizar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $actualizar->handle($quien, $consulta, $request->datos());

        return $this->conAviso(__('consultas.guardada'));
    }

    /** RF-CON-04: cerrar (`estado=cerrada`) o reabrir (`estado=abierta`). */
    public function estado(Request $request, Consulta $consulta, CambiarEstadoConsulta $cambiar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $estado = EstadoConsulta::from($request->validate(['estado' => ['required', Rule::enum(EstadoConsulta::class)]])['estado']);
        $cambiar->handle($quien, $consulta, $estado);

        return $this->conAviso(__($estado === EstadoConsulta::Cerrada ? 'consultas.cerrada' : 'consultas.reabierta'));
    }

    /** RF-CON-04: solo sin respuestas. */
    public function destroy(Request $request, Consulta $consulta, EliminarConsulta $eliminar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $eliminar->handle($quien, $consulta);
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('consultas.eliminada')]);

        return to_route('consultas.index');
    }

    /**
     * RF-CON-05: las asignaciones y, para elegir, todos los encuestadores y barrios (la pantalla
     * ofrece los activos y conserva los inactivos ya asignados).
     *
     * @return array{asignaciones: array<int, array{encuestador_id: int, barrio_id: int, meta: int}>, encuestadores: array<int, array{id: int, codigo: string, nombre: string, activo: bool}>, barrios: array<int, array{id: int, nombre: string, activo: bool}>}
     */
    private function metas(Consulta $consulta): array
    {
        return [
            'asignaciones' => $consulta->asignaciones()->orderBy('encuestador_id')->orderBy('barrio_id')->get()
                ->map(fn (ConsultaAsignacion $a): array => ['encuestador_id' => $a->encuestador_id, 'barrio_id' => $a->barrio_id, 'meta' => $a->meta])->all(),
            'encuestadores' => Usuario::query()->deRol(Rol::Encuestador)->orderByRaw(Colacion::sinMayusculas('codigo'))->get(['id', 'codigo', 'nombre', 'activo'])
                ->map(fn (Usuario $u): array => ['id' => $u->id, 'codigo' => $u->codigo, 'nombre' => $u->nombre, 'activo' => $u->activo])->all(),
            'barrios' => Barrio::query()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'activo'])
                ->map(fn (Barrio $b): array => ['id' => $b->id, 'nombre' => $b->nombre, 'activo' => $b->activo])->all(),
        ];
    }

    private function conAviso(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => $mensaje]);

        return back();
    }

    /** Fecha local de creación, "AAAA-MM-DD". */
    private function fecha(Consulta $consulta): string
    {
        return $consulta->creada_en->setTimezone(FechaLocal::zona())->toDateString();
    }

    /**
     * RF-CON-03: los candidatos activos del E-14, en su orden, más "En blanco" y "No sabe / No
     * responde" si no están ya.
     *
     * @return list<string>
     */
    private function candidatosIniciales(): array
    {
        $candidatos = Candidato::query()->activos()->pluck('nombre')->all();

        foreach ([__('consultas.en_blanco'), __('consultas.no_sabe')] as $fija) {
            if (! in_array(mb_strtolower($fija), array_map(mb_strtolower(...), $candidatos), true)) {
                $candidatos[] = $fija;
            }
        }

        return array_values($candidatos);
    }
}
