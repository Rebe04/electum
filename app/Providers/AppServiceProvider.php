<?php

declare(strict_types=1);

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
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
