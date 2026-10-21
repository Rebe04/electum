<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Fichas\ExportarFichas;
use App\Actions\Usuarios\ActualizarUsuario;
use App\Actions\Usuarios\CerrarSesiones;
use App\Actions\Usuarios\CrearUsuario;
use App\Actions\Usuarios\GenerarCodigo;
use App\Actions\Usuarios\RestablecerClave;
use App\Enums\Rol;
use App\Events\SesionesCerradas;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Usuarios\ActualizarUsuarioRequest;
use App\Http\Requests\Usuarios\CambiarEstadoUsuarioRequest;
use App\Http\Requests\Usuarios\CrearUsuarioRequest;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Usuario;
use App\Queries\FichaLider;
use App\Support\Colacion;
use App\Support\MunicipioPredeterminado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class UsuarioController extends Controller
{
    /** Roles que se listan y se crean desde Usuarios (los testigos tienen su módulo). */
    private const array ROLES = [Rol::Lider, Rol::Coordinador, Rol::Encuestador, Rol::Almacenista, Rol::CoordinadorAgenda, Rol::Candidato, Rol::Admin];

    /**
     * RF-USU-02: usuarios del alcance (RN-03); "Mis líderes" para el coordinador, con filtros para el
     * admin y el candidato (que no tiene acciones: las Policies le niegan todo menos la ficha).
     */
    public function index(Request $request, GenerarCodigo $generarCodigo): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $esAdmin = $quien->rol === Rol::Admin;
        $veTodo = $quien->rol->veTodo();
        $filtros = $this->filtros($request);

        $usuarios = Usuario::query()
            ->paraListado($quien)
            ->when($veTodo, fn ($query) => $query->filtrar(...$filtros))
            ->get();

        return Inertia::render('Usuarios/Index', [
            'filas' => $usuarios->map(fn (Usuario $usuario): array => [
                'id' => $usuario->id,
                'codigo' => $usuario->codigo,
                'nombre' => $usuario->nombre,
                'usuario' => $usuario->usuario,
                'telefono' => $usuario->telefono,
                'correo' => $usuario->correo,
                'rol' => $usuario->rol->value,
                'rol_etiqueta' => $usuario->rol->etiqueta(),
                'activo' => $usuario->activo,
                'coordinador' => $usuario->coordinador?->only(['codigo', 'nombre']),
                'ultimo_acceso' => $usuario->ultimo_acceso?->toIso8601String(),
                'cambiar_clave' => $usuario->cambiar_clave,
                'bloqueado' => LoginRequest::bloqueada($usuario->usuario),
                'registros' => (int) $usuario->getAttribute('registros'),
                'lideres' => (int) $usuario->getAttribute('lideres_asignados'),
                'tiene_ficha' => $usuario->cedula !== null,
                'ficha_pendiente' => $usuario->tieneFichaPendiente(),
                'tiene_foto' => $usuario->foto !== null,
                'puede' => [
                    'editar' => $quien->can('update', $usuario),
                    'restablecer' => $quien->can('restablecerClave', $usuario),
                    'cerrar_sesiones' => $quien->can('cerrarSesiones', $usuario),
                    'estado' => $quien->can('cambiarEstado', $usuario),
                    'ficha' => $quien->can('verFicha', $usuario),
                ],
            ]),
            'filtros' => [...$filtros, 'rol' => $filtros['rol']?->value],
            'siguiente' => $esAdmin
                ? collect(self::ROLES)->mapWithKeys(fn (Rol $rol): array => [$rol->value => $generarCodigo->handle($rol)])
                : null,
            'coordinadores' => $veTodo
                ? Usuario::query()->deRol(Rol::Coordinador)->orderByRaw('lower(codigo)')->get(['id', 'codigo', 'nombre', 'activo'])
                : [],
            // RF-FIC-02: la ficha llega con una recarga parcial (`?ficha={id}`); fuera del alcance, 404.
            'ficha' => Inertia::optional(fn () => $this->ficha($request, $quien)),
            // Opciones del formulario de la ficha: solo al abrir una (misma recarga parcial).
            'catalogosFicha' => Inertia::optional(fn () => [
                'puestos' => Puesto::query()->activos()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'municipio_id', 'mesas']),
                'barrios' => Barrio::query()->activos()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'municipio_id']),
                'municipio_predeterminado' => MunicipioPredeterminado::id(),
            ]),
            'municipios' => Inertia::optional(fn () => Municipio::query()->alfabetico()->get(['id', 'departamento', 'nombre']))->once(),
        ]);
    }

    /** RF-FIC-05: fichas de líderes y coordinadores del alcance a Excel. */
    public function exportar(Request $request, ExportarFichas $exportar): StreamedResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return $exportar->handle($quien);
    }

    /** @return array<string, mixed> */
    private function ficha(Request $request, Usuario $quien): array
    {
        $usuario = Usuario::query()->findOrFail(filter_var($request->query('ficha'), FILTER_VALIDATE_INT) ?: 0);
        Gate::forUser($quien)->authorize('verFicha', $usuario);

        return app(FichaLider::class)->de($usuario);
    }

    /** RF-USU-03: las credenciales se muestran una sola vez (flash). */
    public function store(CrearUsuarioRequest $request, CrearUsuario $crear): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        ['usuario' => $usuario, 'clave' => $clave] = $crear->handle($quien, $request->datos(), $request->ficha());

        Inertia::flash('credenciales', [
            'titulo' => __('usuarios.creado', ['codigo' => $usuario->codigo]),
            'usuario' => $usuario->usuario,
            'clave' => $clave,
        ]);

        return back();
    }

    /** RF-USU-05 (la ruta exige `can:update,usuario`: testigos y soporte 404, otro admin 403). */
    public function update(ActualizarUsuarioRequest $request, Usuario $usuario, ActualizarUsuario $actualizar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $actualizar->handle($quien, $usuario, $request->datos());

        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('usuarios.actualizado')]);

        return back();
    }

    /**
     * RF-USU-09 (la ruta exige `can:cambiarEstado,usuario`): solo el estado; lo demás del otro
     * administrador no se toca. La edición audita, cierra sus sesiones y conserva un admin activo.
     */
    public function estado(CambiarEstadoUsuarioRequest $request, Usuario $usuario, ActualizarUsuario $actualizar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $activo = $request->boolean('activo');
        $actualizar->handle($quien, $usuario, ['activo' => $activo]);

        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __($activo ? 'usuarios.activado' : 'usuarios.desactivado')]);

        return back();
    }

    /** RF-USU-06 (la ruta exige `can:restablecerClave,usuario`): la clave se muestra una sola vez (flash). */
    public function restablecerClave(Request $request, Usuario $usuario, RestablecerClave $restablecer): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $clave = $restablecer->handle($quien, $usuario);

        Inertia::flash('credenciales', [
            'titulo' => __('usuarios.clave_restablecida', ['codigo' => $usuario->codigo]),
            'usuario' => $usuario->usuario,
            'clave' => $clave,
        ]);

        return back();
    }

    /** RF-USU-07 (la ruta exige `can:cerrarSesiones,usuario`): conserva la sesión actual de quien cierra. */
    public function cerrarSesiones(Request $request, Usuario $usuario, CerrarSesiones $cerrar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $cerrar->handle($usuario, $request->session()->getId());

        SesionesCerradas::dispatch($quien, $usuario);
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('usuarios.sesiones_cerradas')]);

        return back();
    }

    /**
     * Filtros del admin tomados de la URL; un valor que no corresponde se ignora.
     *
     * @return array{q: string, rol: Rol|null, coordinador: int|'ninguno'|null, activo: bool, pendientes: bool}
     */
    private function filtros(Request $request): array
    {
        $rol = $request->enum('rol', Rol::class);
        $coordinador = $request->string('coordinador')->toString();

        return [
            'q' => $request->string('q')->squish()->toString(),
            'rol' => in_array($rol, self::ROLES, true) ? $rol : null,
            'coordinador' => match (true) {
                $coordinador === 'ninguno' => 'ninguno',
                ctype_digit($coordinador) => (int) $coordinador,
                default => null,
            },
            'activo' => $request->string('activo')->toString() === '1',
            // No es `ficha`: ese parámetro abre la ficha de un usuario (`?ficha={id}`).
            'pendientes' => $request->string('pendientes')->toString() === '1',
        ];
    }
}
