<?php

declare(strict_types=1);

use App\Http\Middleware\CabecerasSeguridad;
use App\Http\Middleware\CambioClavePendiente;
use App\Http\Middleware\EsDescarga;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IniciarSesion;
use App\Http\Middleware\LimiteSesion;
use App\Http\Middleware\SoloLectura;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Sentry\Laravel\Integration;
use Spatie\Csp\AddCspHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Quien ya tiene sesión y abre /login vuelve al inicio (doc 05 §2.1).
        $middleware->redirectUsersTo('/');

        // RF-AUT-02: `auth.session` en el grupo web cierra las demás sesiones cuando la contraseña cambia.
        $middleware->authenticateSessions();

        $middleware->alias([
            'limite.sesion' => LimiteSesion::class,
            'clave.cambiada' => CambioClavePendiente::class,
            'solo.lectura' => SoloLectura::class,
            EsDescarga::ALIAS => EsDescarga::class,
        ]);

        // El límite de la sesión y la clave temporal se revisan antes de buscar los modelos de la URL:
        // con la sesión vencida o la contraseña temporal, un id inexistente no responde 404.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: LimiteSesion::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: CambioClavePendiente::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: SoloLectura::class);

        // RF-USU-04: el texto de la carga masiva no se recorta; una tabulación al principio es una columna vacía.
        $middleware->trimStrings(except: ['lineas']);

        // Proxies de confianza (X-Forwarded-*): AppServiceProvider con ProxiesConfiables (RNF-12).
        // Solo se atiende el dominio de APP_URL: otra cabecera Host responde 400.
        $middleware->trustHosts();

        // prepend: las cabeceras también salen en errores de middleware global (413, 503, 400).
        $middleware->prepend([
            CabecerasSeguridad::class,
            AddCspHeaders::class,
        ]);

        // Una descarga no es "página anterior" para back() (IniciarSesion).
        $middleware->web(replace: [StartSession::class => IniciarSesion::class]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // RNF-11: lo que Laravel reporta (no validación, 403, 404, 419, 429 ni sesión vencida) va a
        // Sentry si hay SENTRY_LARAVEL_DSN, filtrado por MonitoreoErrores.
        Integration::handles($exceptions);

        // Sesión terminada (vencida, cuenta desactivada, 3 días o contraseña cambiada en otro dispositivo).
        // El 419 y la página de error van en Inertia::handleExceptionsUsing (AppServiceProvider):
        // Laravel guarda un solo callback `respond` y ese método lo ocupa.
        $exceptions->render(function (AuthenticationException $e, Request $request): ?RedirectResponse {
            // La sesión se descarta entera: si la cuenta se reactiva, este dispositivo no vuelve a entrar.
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return null; // 401 estándar {message}
            }

            // Solo quien tenía la aplicación abierta (visita Inertia) ve el aviso.
            if ($request->hasHeader('X-Inertia')) {
                Inertia::flash('toast', ['tipo' => 'aviso', 'mensaje' => __('errores.sesion_terminada')]);
            }

            Inertia::clearHistory();

            // Sin URL pretendida: tras ingresar se va siempre al inicio (en un celular compartido,
            // la siguiente persona no debe caer en la página de la anterior).
            return redirect()->route('login');
        });
    })->create();
