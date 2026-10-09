<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\Rol;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /** Capacidades por rol (doc 05 §1); se comparten con Inertia en `auth.can`. */
    public const array CAPACIDADES = ['registrar', 'supervisar', 'administrar', 'reportar-e14'];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->definirCapacidades();

        // RF-AUT-02: una cuenta desactivada no ingresa y su sesión abierta deja de resolverse.
        Auth::provider('usuarios_activos', fn (Application $app, array $config) => (new EloquentUserProvider($app['hash'], $config['model']))
            ->withQuery(fn (Builder $query) => $query->where('activo', true)));

        // RF-AUT-01: 30 intentos de ingreso cada 15 minutos por IP; el error vuelve al formulario.
        RateLimiter::for('login-ip', fn (Request $request) => Limit::perMinutes(15, 30)
            ->by('login-ip:'.$request->ip())
            ->response(fn () => back()
                ->withErrors(['usuario' => __('auth.throttle', ['minutes' => 15])])
                ->onlyInput('usuario')));
    }

    /** Gates de doc 05 §1: las rutas usan `can:<gate>` dentro del grupo `clave.cambiada`. */
    private function definirCapacidades(): void
    {
        Gate::define('registrar', fn (Usuario $u): bool => in_array($u->rol, [Rol::Admin, Rol::Coordinador, Rol::Lider], true));
        Gate::define('supervisar', fn (Usuario $u): bool => $u->rol->esSupervisor());
        Gate::define('administrar', fn (Usuario $u): bool => $u->rol === Rol::Admin);
        Gate::define('reportar-e14', fn (Usuario $u): bool => $u->rol === Rol::Testigo);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // RF-AUT-05: la misma política en todos los entornos (App\Concerns\ReglasDeClave la usa).
        Password::defaults(fn (): Password => Password::min(8)->max(200)->letters()->numbers());
    }
}
