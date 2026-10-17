<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Testigos\CambiarEstadoTestigo;
use App\Actions\Testigos\EliminarTestigo;
use App\Actions\Testigos\ExportarTestigos;
use App\Actions\Testigos\GuardarTestigo;
use App\Enums\Rol;
use App\Http\Requests\Testigos\GuardarTestigoRequest;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Queries\CoberturaMesas;
use App\Support\Busqueda;
use App\Support\Colacion;
use App\Support\MesasParser;
use App\Support\MunicipioPredeterminado;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TestigoController extends Controller
{
    private const array ESTADOS = ['activos', 'inactivos', 'todos'];

    /**
     * RF-TES-03, RF-TES-08: el listado con el alcance (RN-04) y los filtros, o la cobertura de mesas
     * de toda la campaña (`?vista=cobertura`).
     */
    public function index(Request $request, CoberturaMesas $cobertura): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $vista = $request->query('vista') === 'cobertura' ? 'cobertura' : 'lista';
        $filtros = $this->filtros($request);

        return Inertia::render('Testigos/Index', [
            'vista' => $vista,
            'filtros' => $filtros,
            'filas' => $vista === 'lista' ? $this->filas($quien, $filtros) : [],
            'cobertura' => $vista === 'cobertura' ? $cobertura->calcular() : null,
            'catalogos' => [
                'puestos' => Puesto::query()->with('municipio')->orderByRaw(Colacion::es('nombre'))->get()
                    ->map(fn (Puesto $p): array => ['id' => $p->id, 'nombre' => $p->nombre, 'municipio_id' => $p->municipio_id, 'municipio' => $p->municipio?->nombre, 'mesas' => $p->mesas, 'activo' => $p->activo]),
                'responsabilidades' => Responsabilidad::query()->orderBy('id')->get(['id', 'nombre', 'activo']),
                'municipio_predeterminado' => MunicipioPredeterminado::id(),
            ],
        ]);
    }

    /** RF-TES-04: `registrado_por` = quien lo crea; los avisos de mesas llegan en el aviso. */
    public function store(GuardarTestigoRequest $request, GuardarTestigo $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return $this->guardado($guardar->handle($quien, null, $request->datos()));
    }

    public function update(GuardarTestigoRequest $request, Testigo $testigo, GuardarTestigo $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return $this->guardado($guardar->handle($quien, $testigo, $request->datos()));
    }

    /** RF-TES-05: retirar (`activo=0`) o reactivar (`activo=1`). */
    public function estado(Request $request, Testigo $testigo, CambiarEstadoTestigo $cambiar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $activo = (bool) $request->validate(['activo' => ['required', 'boolean']])['activo'];
        $cambiar->handle($quien, $testigo, $activo);

        return $this->conAviso('exito', __($activo ? 'testigos.reactivado' : 'testigos.retirado'));
    }

    /** RF-TES-07 (admin). */
    public function destroy(Request $request, Testigo $testigo, EliminarTestigo $eliminar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $eliminar->handle($quien, $testigo);

        return $this->conAviso('exito', __('testigos.eliminado'));
    }

    /** RF-TES-09. */
    public function exportar(Request $request, ExportarTestigos $exportar): StreamedResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return $exportar->handle($quien);
    }

    /** @param  list<string>  $avisos */
    private function guardado(array $avisos): RedirectResponse
    {
        return $avisos === []
            ? $this->conAviso('exito', __('testigos.guardado'))
            : $this->conAviso('aviso', __('testigos.guardado_con_avisos', ['avisos' => implode(' ', $avisos)]));
    }

    private function conAviso(string $tipo, string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['tipo' => $tipo, 'mensaje' => $mensaje]);

        return back();
    }

    /** @return array{q: string, puesto: int|null, responsabilidad: int|null, estado: string, sin_mesa: bool} */
    private function filtros(Request $request): array
    {
        $entero = fn (string $clave): ?int => ($v = filter_var($request->query($clave), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) === false ? null : $v;
        $estado = $request->query('estado');

        return [
            'q' => str(is_string($request->query('q')) ? $request->query('q') : '')->squish()->toString(),
            'puesto' => $entero('puesto'),
            'responsabilidad' => $entero('responsabilidad'),
            'estado' => is_string($estado) && in_array($estado, self::ESTADOS, true) ? $estado : 'activos',
            'sin_mesa' => $request->query('sin_mesa') === '1',
        ];
    }

    /**
     * Orden: puesto, primera mesa (sin mesa al final) y nombre.
     *
     * @param  array{q: string, puesto: int|null, responsabilidad: int|null, estado: string, sin_mesa: bool}  $filtros
     * @return array<int, array<string, mixed>>
     */
    private function filas(Usuario $quien, array $filtros): array
    {
        $admin = $quien->rol === Rol::Admin;

        return Testigo::query()->visiblePara($quien)
            ->join('puestos', 'puestos.id', '=', 'testigos.puesto_id')
            ->select('testigos.*')
            ->with(['puesto.municipio', 'responsabilidad:id,nombre', 'usuario:id,usuario,activo,cambiar_clave,ultimo_acceso', 'registradoPor:id,codigo,nombre'])
            ->withCount('reportes')
            ->when($filtros['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('testigos.nombre_completo', 'ilike', Busqueda::contiene($filtros['q']))
                ->orWhere('testigos.cedula', 'ilike', Busqueda::contiene($filtros['q']))
                ->orWhere('testigos.telefono', 'ilike', Busqueda::contiene($filtros['q']))))
            ->when($filtros['puesto'], fn (Builder $q, int $id) => $q->where('testigos.puesto_id', $id))
            ->when($filtros['responsabilidad'], fn (Builder $q, int $id) => $q->where('testigos.responsabilidad_id', $id))
            ->when($filtros['estado'] !== 'todos', fn (Builder $q) => $q->where('testigos.activo', $filtros['estado'] === 'activos'))
            ->when($filtros['sin_mesa'], fn (Builder $q) => $q->whereNull('testigos.mesas'))
            ->orderByRaw(Colacion::sinMayusculas('puestos.nombre'))
            ->orderByRaw('(testigos.mesas->>0)::int nulls last')
            ->orderByRaw(Colacion::sinMayusculas('testigos.nombre_completo'))
            ->orderBy('testigos.id')
            ->get()
            ->map(fn (Testigo $t): array => [
                'id' => $t->id,
                'nombre_completo' => $t->nombre_completo,
                'cedula' => $t->cedula,
                'telefono' => $t->telefono,
                'correo' => $t->correo,
                'puesto_id' => $t->puesto_id,
                'puesto' => $t->puesto?->nombre,
                'municipio' => $t->puesto?->municipio?->etiqueta,
                'mesas' => $t->mesas,
                'mesas_texto' => MesasParser::escribir($t->mesas ?? []),
                'responsabilidad_id' => $t->responsabilidad_id,
                'responsabilidad' => $t->responsabilidad?->nombre,
                'observaciones' => $t->observaciones,
                'activo' => $t->activo,
                'creado' => $t->creado_en->toIso8601String(),
                'acceso' => $t->usuario === null ? null : [
                    'usuario' => $t->usuario->usuario,
                    'activo' => $t->usuario->activo,
                    'pendiente' => $t->usuario->cambiar_clave,
                    'ultimo_acceso' => $t->usuario->ultimo_acceso?->toIso8601String(),
                ],
                'reportes' => (int) $t->getAttribute('reportes_count'),
                ...($admin ? ['registrado_por' => $t->registradoPor?->only(['codigo', 'nombre'])] : []),
            ])
            ->all();
    }
}
