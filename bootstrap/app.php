<?php

declare(strict_types=1);

use App\Exceptions\Respuestas;
use App\Http\Middleware\CabecerasSeguridad;
use App\Http\Middleware\CambioClavePendiente;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LimiteSesion;
use App\Http\Middleware\UsuarioActivo;
use App\Http\Middleware\VerificarRol;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Csp\AddCspHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Quien ya tiene sesión y abre /login vuelve al inicio (doc 05 §2.1).
        $middleware->redirectUsersTo('/');

        // El cambio de contraseña aún usa `actual`/`nueva` (TrimStrings solo excluye los nombres
        // de Laravel). La Tarea 8 los renombra y quita esta excepción.
        $middleware->trimStrings(except: [
            fn (Request $request): bool => $request->is('cuenta/clave'),
        ]);

        $middleware->alias([
            'usuario.activo' => UsuarioActivo::class,
            'limite.sesion' => LimiteSesion::class,
            'rol' => VerificarRol::class,
            'clave.cambiada' => CambioClavePendiente::class,
        ]);

        // Solo se confía en X-Forwarded-* si vienen del proxy inverso local (127.0.0.1), nunca de clientes.
        $middleware->trustProxies(at: ['127.0.0.1']);

        // prepend: las cabeceras también salen en errores de middleware global (413, 503, 400).
        $middleware->prepend([
            CabecerasSeguridad::class,
            AddCspHeaders::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Respuestas::registrar($exceptions);
    })->create();
