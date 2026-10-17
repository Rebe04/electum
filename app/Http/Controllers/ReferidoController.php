<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Referidos\ActualizarReferido;
use App\Actions\Referidos\DescartarReferido;
use App\Actions\Referidos\RegistrarReferido;
use App\Actions\Referidos\RestaurarReferido;
use App\Enums\Rol;
use App\Http\Requests\Referidos\ActualizarReferidoRequest;
use App\Http\Requests\Referidos\DescartarReferidoRequest;
use App\Http\Requests\Referidos\RegistrarReferidoRequest;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use App\Support\Colacion;
use App\Support\FiltrosRegistros;
use App\Support\MunicipioPredeterminado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReferidoController extends Controller
{
    /** Últimos filtros del listado en la sesión del servidor (nunca en el navegador). */
    private const string FILTROS_EN_SESION = 'filtros.registros';

    /**
     * RF-REF-05: registros del alcance (RN-02), 50 por página, del más nuevo al más viejo.
     * Sin filtros en la URL vuelve al último listado filtrado de la sesión; `?limpiar=1` lo olvida.
     * `otros` (cuántos más tienen la cédula) solo llega a los supervisores (RN-15). La lista completa
     * de municipios (`municipios`) es opcional: solo la pide el modal de edición.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $sesion = $request->session();

        if ($request->query('limpiar') !== null) {
            $sesion->forget(self::FILTROS_EN_SESION);

            return to_route('referidos.index');
        }

        $filtros = FiltrosRegistros::desde($request, $quien);
        $guardados = $sesion->get(self::FILTROS_EN_SESION);

        if ($request->query() === [] && is_array($guardados) && $guardados !== []) {
            return to_route('referidos.index', $guardados);
        }

        $sesion->put(self::FILTROS_EN_SESION, $filtros->consulta());
        $supervisor = $quien->rol->esSupervisor();

        $filas = Referido::query()
            ->visiblePara($quien)
            ->filtrar($filtros)
            ->conOtros()
            ->with(['municipio', 'puesto:id,nombre', 'barrio:id,nombre', 'lider:id,codigo,nombre'])
            ->orderByDesc('referidos.id')
            ->paginate(50, pageName: 'pagina')
            ->withQueryString()
            ->through(fn (Referido $referido): array => $this->fila($referido, $supervisor));

        // La página guardada (o pedida) ya no existe, p. ej. tras descartar: se va a la última.
        if ($filas->currentPage() > $filas->lastPage()) {
            $consulta = $filtros->conPagina($filas->lastPage())->consulta();
            $consulta === [] ? $sesion->forget(self::FILTROS_EN_SESION) : $sesion->put(self::FILTROS_EN_SESION, $consulta);

            return to_route('referidos.index', $consulta);
        }

        return Inertia::render('Registros/Index', [
            'filas' => $filas,
            'filtros' => $filtros->toArray(),
            'catalogos' => $this->catalogosDelListado($quien),
            // Lista completa para el lugar al editar (RF-REF-11): se pide al abrir el primer modal.
            'municipios' => Inertia::optional(fn () => Municipio::query()->alfabetico()->get(['id', 'departamento', 'nombre']))->once(),
        ]);
    }

    /**
     * RF-REF-03, RF-REF-11: formulario con los puestos y barrios activos y, para el soporte, los
     * líderes. La lista completa de municipios llega diferida y el navegador la conserva entre
     * visitas. La URL de la Registraduría y la autorización de datos son props compartidas (`app`).
     */
    public function create(Request $request): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return Inertia::render('Registrar/Create', [
            'catalogos' => [
                'puestos' => Puesto::query()->activos()->orderByRaw(Colacion::es('nombre'))
                    ->get(['id', 'nombre', 'municipio_id', 'mesas']),
                'barrios' => Barrio::query()->activos()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre']),
                'municipio_predeterminado' => MunicipioPredeterminado::id(),
                // Solo el soporte elige el líder responsable (RN-20): usuarios activos que pueden tener personas.
                'lideres' => $quien->soporte
                    ? Usuario::query()->whereIn('rol', [Rol::Lider->value, Rol::Coordinador->value, Rol::Admin->value])
                        ->where('soporte', false)->where('activo', true)
                        ->orderByRaw('lower(codigo)')->get(['id', 'codigo', 'nombre', 'rol', 'activo'])
                    : [],
            ],
            'municipios' => Inertia::defer(fn () => Municipio::query()->alfabetico()->get(['id', 'departamento', 'nombre']))->once(),
        ]);
    }

    /** RF-REF-03: a nombre de quien registra (el soporte, del líder que elige); el formulario se limpia al volver. */
    public function store(RegistrarReferidoRequest $request, RegistrarReferido $registrar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $lider = $request->liderResponsable() === null ? null : Usuario::query()->findOrFail($request->liderResponsable());
        ['duplicado' => $duplicado] = $registrar->handle($quien, $request->datos(), $request->autorizoDatos(), $request->confirmaDuplicado(), $lider);

        Inertia::flash('toast', $duplicado
            ? ['tipo' => 'aviso', 'mensaje' => __('referidos.registrado_duplicado')]
            : ['tipo' => 'exito', 'mensaje' => __('referidos.registrado')]);

        return back();
    }

    /** RF-REF-06: editar y, si es supervisor, reasignar (el alcance lo revisa ReferidoPolicy). */
    public function update(ActualizarReferidoRequest $request, Referido $referido, ActualizarReferido $actualizar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $actualizar->handle($quien, $referido, $request->datos(), $request->liderDestino(), $request->confirmaDuplicado());

        return $this->conAviso('referidos.guardado');
    }

    /** RF-REF-07: descartar (sup.). */
    public function descartar(DescartarReferidoRequest $request, Referido $referido, DescartarReferido $descartar): RedirectResponse
    {
        $descartar->handle($referido, $request->motivo());

        return $this->conAviso('referidos.descartado');
    }

    /** RF-REF-08: restaurar (sup.). */
    public function restaurar(Referido $referido, RestaurarReferido $restaurar): RedirectResponse
    {
        $restaurar->handle($referido);

        return $this->conAviso('referidos.restaurado');
    }

    /** RF-REF-09: eliminar definitivamente (admin); lo audita ReferidoObserver. */
    public function destroy(Referido $referido): RedirectResponse
    {
        $referido->delete();

        return $this->conAviso('referidos.eliminado');
    }

    private function conAviso(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __($mensaje)]);

        return back();
    }

    /**
     * Fila del listado (RF-REF-05).
     *
     * @return array<string, mixed>
     */
    private function fila(Referido $referido, bool $supervisor): array
    {
        $otros = (int) $referido->otros;

        return [
            'id' => $referido->id,
            'nombre_completo' => $referido->nombre_completo,
            'cedula' => $referido->cedula,
            'telefono' => $referido->telefono,
            'municipio_id' => $referido->municipio_id,
            'municipio' => $referido->municipio_nombre,
            'puesto_id' => $referido->puesto_id,
            'puesto_texto' => $referido->puesto_texto,
            'puesto' => $referido->puesto_nombre,
            'mesa' => $referido->mesa,
            'barrio_id' => $referido->barrio_id,
            'barrio' => $referido->barrio?->nombre,
            'lider' => $referido->lider?->only(['id', 'codigo', 'nombre']),
            'estado' => $referido->estado->value,
            'motivo' => $referido->motivo_descarte,
            'creado' => $referido->creado_en->toIso8601String(),
            'duplicado' => $otros > 0,
            ...($supervisor ? ['otros' => $otros] : []),
        ];
    }

    /**
     * Opciones de los filtros (RF-REF-11): municipios usados en referidos o puestos, barrios y
     * puestos (también inactivos: filtran lo ya registrado), líderes del alcance (sup.) sin
     * testigos, encuestadores ni soporte, y coordinadores (admin).
     *
     * @return array<string, mixed>
     */
    private function catalogosDelListado(Usuario $quien): array
    {
        $usados = Referido::query()->select('municipio_id')->union(Puesto::query()->select('municipio_id')->whereNotNull('municipio_id'));

        return [
            'municipios' => Municipio::query()->whereIn('id', $usados)->alfabetico()->get(['id', 'departamento', 'nombre']),
            'barrios' => Barrio::query()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'activo']),
            'puestos' => Puesto::query()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'municipio_id', 'activo']),
            'lideres' => $quien->rol->esSupervisor()
                ? Usuario::query()->visiblePara($quien)
                    ->whereNotIn('rol', [Rol::Testigo->value, Rol::Encuestador->value])
                    ->where('soporte', false)
                    ->orderByRaw('lower(codigo)')
                    ->get(['id', 'codigo', 'nombre', 'rol', 'activo'])
                : [],
            'coordinadores' => $quien->rol === Rol::Admin
                ? Usuario::query()->deRol(Rol::Coordinador)->orderByRaw('lower(codigo)')->get(['id', 'codigo', 'nombre', 'activo'])
                : [],
        ];
    }
}
