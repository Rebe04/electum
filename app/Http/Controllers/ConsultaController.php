<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Consultas\ActualizarConsulta;
use App\Actions\Consultas\CambiarEstadoConsulta;
use App\Actions\Consultas\CrearConsulta;
use App\Actions\Consultas\EliminarConsulta;
use App\Actions\Consultas\ExportarConsulta;
use App\Actions\Consultas\RestaurarConsulta;
use App\Actions\Consultas\VerResultados;
use App\Enums\EstadoConsulta;
use App\Enums\Rol;
use App\Http\Requests\Consultas\GuardarConsultaRequest;
use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaOpcion;
use App\Models\ConsultaPregunta;
use App\Models\Usuario;
use App\Queries\ResultadosConsulta;
use App\Queries\TrabajoDeCampo;
use App\Support\Colacion;
use App\Support\FechaLocal;
use App\Support\FiltrosConsulta;
use App\Support\Mapas;
use App\Support\Mapas\Ubicador;
use App\Support\MunicipioPredeterminado;
use App\Support\PreguntasConsulta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Consultas internas (RF-CON-02…04), solo el administrador (RN-19). */
final class ConsultaController extends Controller
{
    /** Pestañas de la consulta (RF-CON-02), la primera es la predeterminada. */
    public const array PESTANAS = ['campo', 'resultados', 'mapa', 'metas', 'configuracion'];

    public const array PESTANAS_LECTURA = ['resultados', 'mapa'];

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
                'preguntas' => $c->preguntas_count,
                'por_revisar' => $c->por_revisar,
                'creada' => $this->fecha($c),
            ])->all(),
            // RF-CON-04: consultas eliminadas a las que les llegaron respuestas guardadas.
            'eliminadas' => Consulta::query()->onlyTrashed()->whereHas('revisiones', fn ($q) => $q->porRevisar())
                ->withCount(['revisiones as por_revisar' => fn ($q) => $q->porRevisar()])->get()
                ->map(fn (Consulta $c): array => ['id' => $c->id, 'nombre' => $c->nombre, 'por_revisar' => $c->por_revisar])->all(),
            'hay_encuestadores' => Usuario::query()->deRol(Rol::Encuestador)->activos()->exists(),
            'plantilla' => PreguntasConsulta::plantilla(),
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
    public function show(Request $request, Consulta $consulta, TrabajoDeCampo $campo, VerResultados $ver, ResultadosConsulta $resultados, Mapas $mapas): Response
    {
        // El candidato solo ve los resultados y su mapa (RF-CAN-02).
        $pestanas = Gate::allows('solo-lectura') ? self::PESTANAS_LECTURA : self::PESTANAS;
        $pestana = $request->query('pestana');
        $pestana = is_string($pestana) && in_array($pestana, $pestanas, true) ? $pestana : $pestanas[0];

        return Inertia::render('Consultas/Show', [
            'pestana' => $pestana,
            'pestanas' => $pestanas,
            'consulta' => [
                'id' => $consulta->id,
                'nombre' => $consulta->nombre,
                'estado' => $consulta->estado->value,
                'preguntas' => array_values($consulta->preguntas()->with('opciones')->get()->map(fn (ConsultaPregunta $p): array => [
                    'id' => $p->id,
                    'texto' => $p->texto,
                    'opciones' => array_values($p->opciones->map(fn (ConsultaOpcion $o): string => $o->texto)->all()),
                    'principal' => $p->principal,
                ])->all()),
                'opcion_campana' => $consulta->loadMissing('preguntas.opciones')->opcionCampana()?->texto,
                'creada' => $this->fecha($consulta),
                'tiene_respuestas' => $consulta->tieneRespuestas(),
            ],
            'campo' => $pestana === 'campo' ? $campo->calcular($consulta) : null,
            ...$this->resultados($request, $consulta, $pestana, $ver, $resultados, $mapas),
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

    /** RF-CON-04: vuelve cerrada, para revisar lo que llegó después de eliminarla. */
    public function restaurar(Request $request, Consulta $consulta, RestaurarConsulta $restaurar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $restaurar->handle($quien, $consulta);
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('consultas.restaurada')]);

        return to_route('consultas.show', ['consulta' => $consulta, 'pestana' => 'campo']);
    }

    /**
     * Pestañas Resultados y Mapa (RF-CON-08, RF-CON-09): mismos filtros (validados) y la misma
     * auditoría; el mapa además trae los totales por zona del plano del municipio predeterminado.
     *
     * @return array{resultados: array<string, mixed>|null, mapa: array<string, mixed>|null, filtros?: array<string, mixed>, barrios_filtro?: list<array{id: int, nombre: string, activo: bool}>}
     */
    private function resultados(Request $request, Consulta $consulta, string $pestana, VerResultados $ver, ResultadosConsulta $resultados, Mapas $mapas): array
    {
        if ($pestana !== 'resultados' && $pestana !== 'mapa') {
            return ['resultados' => null, 'mapa' => null];
        }

        /** @var Usuario $quien */
        $quien = $request->user();
        $filtros = FiltrosConsulta::desde($request);

        // Resultados y Mapa leen las mismas respuestas agrupadas: una sola lectura.
        $lectura = $resultados->leer($consulta, $filtros);
        $cruce = $request->integer('cruce') ?: null;

        return [
            'filtros' => [...$filtros->toArray(), 'cruce' => $cruce],
            'barrios_filtro' => array_values(Barrio::query()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'activo'])
                ->map(fn (Barrio $b): array => ['id' => $b->id, 'nombre' => $b->nombre, 'activo' => $b->activo])->all()),
            'resultados' => $ver->handle($quien, $consulta, $filtros, $lectura, $cruce),
            'mapa' => $pestana === 'mapa' ? $this->mapa($consulta, $filtros, $resultados, $mapas, $lectura) : null,
        ];
    }

    /**
     * RF-CON-09: el plano del municipio predeterminado (RF-MAP-04) con quién va adelante por zona.
     * Barrios siempre; veredas solo si alguna tiene consultas. Null si el municipio no tiene mapa o la
     * consulta no tiene pregunta principal.
     *
     * @param  array{barrios: array<int, array{barrio: string, n: int}>, valores: list<array{barrio_id: int, pregunta_id: int, opcion_id: int, n: int}>}  $lectura
     * @return array<string, mixed>|null
     */
    private function mapa(Consulta $consulta, FiltrosConsulta $filtros, ResultadosConsulta $resultados, Mapas $mapas, array $lectura): ?array
    {
        $principal = $consulta->preguntaPrincipal();

        if ($principal === null) {
            return null;
        }

        $municipio = MunicipioPredeterminado::municipio();
        $ubicador = Ubicador::de($mapas, $municipio->departamento, $municipio->nombre);

        if ($ubicador === null) {
            return null;
        }

        $zonas = $resultados->porZona($consulta, $filtros, $ubicador, $lectura);
        $niveles = [];

        foreach (['barrios', 'veredas'] as $clave) {
            foreach ($mapas->niveles($municipio->departamento, $municipio->nombre) as $nivel) {
                if ($nivel['clave'] === $clave && ($clave === 'barrios' || $zonas['veredas'] !== [])) {
                    $niveles[] = [...$nivel, 'titulo' => __("mapa.pestanas_inicio.{$clave}")];
                }
            }
        }

        return [
            'niveles' => $niveles,
            'municipio' => $municipio->nombre,
            'candidatos' => array_values($principal->opciones->map(fn (ConsultaOpcion $o): string => $o->texto)->all()),
            ...$zonas,
        ];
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

    /** RF-CON-10: con los filtros de Resultados (validados); se audita al terminar. */
    public function exportar(Request $request, Consulta $consulta, ExportarConsulta $exportar): StreamedResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return $exportar->handle($quien, $consulta, FiltrosConsulta::desde($request));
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
}
