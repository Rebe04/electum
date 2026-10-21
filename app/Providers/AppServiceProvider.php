<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\UsuariosActivosProvider;
use App\Enums\Rol;
use App\Enums\TipoMovimiento;
use App\Models\MovimientoAlmacen;
use App\Models\Usuario;
use App\Support\Mapas;
use App\Support\ProxiesConfiables;
use App\Support\TextosError;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /** Capacidades por rol (doc 05 §1); se comparten con Inertia en `auth.can`. */
    public const array CAPACIDADES = ['registrar', 'supervisar', 'administrar', 'reportar-e14', 'encuestar', 'operar-almacen', 'ver-todo', 'solo-lectura'];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Los archivos de mapa se leen una vez por petición aunque varias clases los pidan (RF-MAP-04).
        $this->app->scoped(Mapas::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        // RNF-12: en cada arranque (el valor es estático en TrustProxies y no debe arrastrarse).
        ProxiesConfiables::aplicar();
        $this->definirCapacidades();
        $this->configurarErrores();

        // Las pruebas E2E usan siempre lo compilado (con el service worker), aunque en la misma
        // máquina esté abierto el servidor de desarrollo de Vite (public/hot).
        if ($this->app->environment('e2e')) {
            Vite::useHotFile(storage_path('framework/vite.hot.e2e'));
        }

        // RF-AUT-02: una cuenta desactivada no ingresa y su sesión abierta deja de resolverse.
        // RF-SIS-10: acepta una vez la clave de una cuenta importada del sistema anterior.
        Auth::provider('usuarios_activos', fn (Application $app, array $config) => (new UsuariosActivosProvider($app['hash'], $config['model']))
            ->withQuery(fn (Builder $query) => $query->where('activo', true)));

        // RF-AUT-01: 30 intentos fallidos de ingreso cada 15 minutos por IP; el error vuelve al
        // formulario. Un ingreso correcto no cuenta (MEJORA-08: testigos tras la misma IP del operador).
        RateLimiter::for('login-ip', fn (Request $request) => Limit::perMinutes(15, 30)
            ->by('login-ip:'.$request->ip())
            ->after(fn (): bool => Auth::guard('web')->guest())
            ->response(fn () => back()
                ->withErrors(['usuario' => trans_choice('auth.throttle', 15, ['minutes' => 15])])
                ->onlyInput('usuario')));

        // RF-DIA-04: 30 envíos del E-14 por minuto y usuario (alcanza para vaciar la cola sin señal).
        RateLimiter::for('reportes', fn (Request $request) => Limit::perMinute(30)
            ->by('reportes:'.$request->user()?->getAuthIdentifier()));

        // RF-REF-04: 120 verificaciones de cédula por minuto y usuario (429 estándar). Limitador con
        // nombre: un `throttle:N,M` sin nombre compartiría el contador con el cambio de clave.
        RateLimiter::for('verificar-cedula', fn (Request $request) => Limit::perMinute(120)
            ->by('verificar-cedula:'.$request->user()?->getAuthIdentifier()));

        // RF-REF-12: lo mismo para el teléfono repetido, con su propio contador.
        RateLimiter::for('verificar-telefono', fn (Request $request) => Limit::perMinute(120)
            ->by('verificar-telefono:'.$request->user()?->getAuthIdentifier()));

        // Cada revisión lee y valida hasta 5.000 filas (RF-IMP-02…06).
        RateLimiter::for('importaciones', fn (Request $request) => Limit::perMinute(10)
            ->by('importaciones:'.$request->user()?->getAuthIdentifier()));

        // Guardar la ficha y cambiar la foto (cada foto se decodifica con GD): RF-FIC-03, RF-FIC-04.
        RateLimiter::for('fichas', fn (Request $request) => Limit::perMinute(30)
            ->by('fichas:'.$request->user()?->getAuthIdentifier()));

        // Cada informe recorre los registros del alcance (RF-INF-02, RF-INF-03).
        RateLimiter::for('informes', fn (Request $request) => Limit::perMinute(60)
            ->by('informes:'.$request->user()?->getAuthIdentifier()));

        // Cada descarga de Excel puede leer toda la base (RF-INF-04): a lo más 10 por minuto por usuario.
        RateLimiter::for('exportaciones', fn (Request $request) => Limit::perMinute(10)
            ->by('exportaciones:'.$request->user()?->getAuthIdentifier()));

        // RF-CON-12: 40 respuestas de consultas por minuto y usuario (la cola sin señal envía de a una).
        RateLimiter::for('respuestas-consulta', fn (Request $request) => Limit::perMinute(40)
            ->by('respuestas-consulta:'.$request->user()?->getAuthIdentifier())
            ->response(fn (Request $request, array $cabeceras) => response()->json(['message' => __('consultas.demasiados_envios')], 429, $cabeceras)));

        // RF-ALM-05: 30 búsquedas de cédula por minuto y usuario (POST de la búsqueda); al pasarse,
        // vuelve a la pantalla con el aviso en el campo.
        RateLimiter::for('buscar-cedula-almacen', fn (Request $request) => Limit::perMinute(30)
            ->by('buscar-cedula-almacen:'.$request->user()?->getAuthIdentifier())
            ->response(fn (Request $request) => to_route($request->input('pantalla') === 'devolucion' ? 'almacen.devoluciones.create' : 'almacen.entregas.create')
                ->withErrors(['cedula' => __('almacen.demasiadas_busquedas')])));
    }

    /**
     * Página de error Inertia y página vencida (419), doc 03 §8.
     *
     * Este callback ocupa el único `respond` del manejador de excepciones, por eso el 419 también vive aquí.
     */
    private function configurarErrores(): void
    {
        Inertia::handleExceptionsUsing(function (ExceptionResponse $error): ?Response {
            $status = $error->statusCode();

            if ($error->request->expectsJson()) {
                return null; // JSON estándar de Laravel ({message} o {message, errors})
            }

            if ($status === 419) {
                Inertia::flash('toast', ['tipo' => 'aviso', 'mensaje' => __('errores.pagina_vencida')]);

                // 303: el navegador repite con GET aunque el envío fuera PUT o DELETE.
                return redirect()->to(self::paginaAnterior($error->request), 303);
            }

            // Todo 4xx (403, 404, 405, 413, 429…) y, sin APP_DEBUG, todo 5xx: nunca la página de Symfony
            // (en inglés y con <style> sin nonce). Con APP_DEBUG el 5xx muestra la depuración de Laravel.
            $cliente = $status >= 400 && $status < 500;
            $servidor = $status >= 500 && ! app()->hasDebugModeEnabled();

            if (! $cliente && ! $servidor) {
                return null;
            }

            try {
                $pagina = $error->render('error', ['status' => $status, ...TextosError::de($status, self::motivoDenegado($error->exception))])
                    ->withSharedData()->toResponse($error->request);
            } catch (Throwable $e) {
                // Si la página no se puede armar (p. ej. base de datos caída), queda la respuesta estándar
                // (resources/views/errors: en español y con nonce).
                report($e);

                return null;
            }

            // La página es una respuesta nueva: conserva las cabeceras de la excepción (p. ej. Retry-After del 429).
            if ($error->exception instanceof HttpExceptionInterface) {
                $pagina->headers->add($error->exception->getHeaders());
            }

            return $pagina;
        });
    }

    /**
     * Página anterior guardada en la sesión, solo si es de esta aplicación; si no, el inicio.
     * No se usa `back()`: seguiría un `Referer` ajeno.
     */
    private static function paginaAnterior(Request $request): string
    {
        $anterior = $request->hasSession() ? $request->session()->previousUrl() : null;

        if (is_string($anterior) && str_starts_with($anterior.'/', $request->getSchemeAndHttpHost().'/')) {
            return $anterior;
        }

        return route('inicio');
    }

    /** El mensaje propio con el que un Gate negó el acceso (p. ej. RF-DIA-01), si lo tiene. */
    private static function motivoDenegado(Throwable $e): ?string
    {
        do {
            if ($e instanceof AuthorizationException) {
                return $e->response()->message();
            }
        } while (($e = $e->getPrevious()) !== null);

        return null;
    }

    /** Gates de doc 05 §1: las rutas usan `can:<gate>` dentro del grupo `clave.cambiada`. */
    private function definirCapacidades(): void
    {
        Gate::define('registrar', fn (Usuario $u): bool => in_array($u->rol, [Rol::Admin, Rol::Coordinador, Rol::Lider], true));
        Gate::define('supervisar', fn (Usuario $u): bool => $u->rol->esSupervisor());
        Gate::define('administrar', fn (Usuario $u): bool => $u->rol === Rol::Admin);
        // RF-DIA-01: además del rol, un testigo activo enlazado; si no, se indica llamar a la coordinación.
        Gate::define('reportar-e14', fn (Usuario $u): GateResponse => match (true) {
            $u->rol !== Rol::Testigo => GateResponse::deny(),
            $u->testigo?->activo === true => GateResponse::allow(),
            default => GateResponse::deny(__('dia.sin_testigo')),
        });
        Gate::define('encuestar', fn (Usuario $u): bool => $u->rol === Rol::Encuestador);
        // RF-ALM-01: el almacén lo operan el administrador y el almacenista (RN-21).
        Gate::define('operar-almacen', fn (Usuario $u): bool => in_array($u->rol, [Rol::Admin, Rol::Almacenista], true));
        // RF-AGE-01: la agenda la ven y la manejan el administrador y el coordinador de agenda; el
        // informe y los ajustes son del administrador (RN-22).
        Gate::define('ver-agenda', fn (Usuario $u): bool => in_array($u->rol, [Rol::Admin, Rol::CoordinadorAgenda, Rol::Candidato], true));
        Gate::define('gestionar-agenda', fn (Usuario $u): bool => in_array($u->rol, [Rol::Admin, Rol::CoordinadorAgenda], true));
        Gate::define('informe-agenda', fn (Usuario $u): bool => $u->rol->veTodo());
        // RN-23, RF-CAN-03: lectura del candidato (las acciones conservan sus gates de escritura).
        Gate::define('ver-campana', fn (Usuario $u): bool => in_array($u->rol, [Rol::Admin, Rol::Coordinador, Rol::Lider, Rol::Candidato], true));
        Gate::define('ver-supervision', fn (Usuario $u): bool => $u->rol->veComoSupervisor());
        Gate::define('ver-consultas', fn (Usuario $u): bool => $u->rol->veTodo());
        Gate::define('ver-almacen', fn (Usuario $u): bool => in_array($u->rol, [Rol::Admin, Rol::Almacenista, Rol::Candidato], true));
        Gate::define('ver-mapa-entregas', fn (Usuario $u): bool => $u->rol->veTodo());
        // 2026-10-21: Usuarios y las fichas en solo lectura para el candidato (RF-CAN-02).
        Gate::define('ver-usuarios', fn (Usuario $u): bool => $u->rol->veComoSupervisor());
        Gate::define('ver-todo', fn (Usuario $u): bool => $u->rol->veTodo());
        Gate::define('solo-lectura', fn (Usuario $u): bool => $u->rol === Rol::Candidato);
        // RF-CTA-02: su correo y la casilla de los recordatorios, en Mi cuenta.
        Gate::define('recibir-recordatorios', fn (Usuario $u): bool => $u->rol->recibeRecordatorios());
        // RF-ALM-09: "Mis insumos" para el coordinador o líder con al menos una entrega a su nombre.
        Gate::define('recibir-insumos', fn (Usuario $u): bool => in_array($u->rol, [Rol::Coordinador, Rol::Lider], true)
            && MovimientoAlmacen::query()->where('usuario_id', $u->id)->where('tipo', TipoMovimiento::Entrega->value)->exists());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // doc 05 §5: las respuestas JSON van sin la envoltura `data`.
        JsonResource::withoutWrapping();

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // RF-AUT-05: la misma política en todos los entornos (App\Concerns\ReglasDeClave la usa).
        // Dígitos ASCII: numbers() acepta cualquier número Unicode (², ½).
        Password::defaults(fn (): Password => Password::min(8)->max(200)->letters()->rules(['regex:/[0-9]/']));
    }
}
