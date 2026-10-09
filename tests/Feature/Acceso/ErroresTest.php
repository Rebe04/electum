<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Usuario;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\assertGuest;
use function Pest\Laravel\call;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeaders;
use function Pest\Laravel\withSession;

/**
 * Aviso que recibe quien tenía la aplicación abierta cuando su sesión terminó.
 *
 * @return array{tipo: string, mensaje: string}
 */
function avisoSesionTerminada(): array
{
    return ['tipo' => 'aviso', 'mensaje' => 'Su sesión terminó. Ingrese de nuevo.'];
}

/**
 * La siguiente página de ingreso (visita Inertia) tras el redirect.
 *
 * @return TestResponse<Response>
 */
function paginaDeIngreso(): TestResponse
{
    Auth::forgetGuards();

    return withHeaders(cabecerasInertia())->get(route('login'))->assertOk();
}

/**
 * Página HTML compatible con la CSP: sin 'unsafe-inline' y cada <script>/<style> con el nonce de la cabecera.
 *
 * @param  TestResponse<Response>  $r
 */
function paginaConNonce(TestResponse $r): void
{
    $csp = (string) $r->headers->get('Content-Security-Policy');
    preg_match("/style-src 'self' 'nonce-([^']+)'/", $csp, $m);
    $nonce = $m[1] ?? '';
    $html = (string) $r->getContent();

    expect($csp)->not->toContain('unsafe-inline')
        ->and($nonce)->not->toBe('')
        ->and($html)->not->toContain('Whoops')
        ->and($html)->not->toContain('Symfony');

    preg_match_all('/<(?:script|style)\b[^>]*>/i', $html, $etiquetas);
    foreach ($etiquetas[0] as $etiqueta) {
        if (! str_contains($etiqueta, 'type="application/json"')) {
            expect($etiqueta)->toContain('nonce="'.$nonce.'"');
        }
    }
}

/** @return TestResponse<Response> */
function envioDemasiadoGrande(): TestResponse
{
    return call('POST', '/login', [], [], [], ['CONTENT_LENGTH' => '999999999999']);
}

beforeEach(function () {
    config(['app.debug' => false, 'csp.enabled_while_hot_reloading' => true]);

    Route::middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada', 'can:administrar'])
        ->get('/_prueba/admin', fn () => 'ok');

    Route::middleware('web')->group(function () {
        Route::get('/_prueba/fallo', fn () => throw new RuntimeException('detalle interno'));
        Route::post('/_prueba/validacion', fn (Request $r) => $r->validate(['nombre' => 'required']));
        Route::get('/_prueba/limitada', fn () => 'ok')->middleware('throttle:1,1');
    });
});

describe('RNF Errores', function () {
    it('una visita Inertia a una ruta inexistente muestra la página de error 404', function () {
        withHeaders(cabecerasInertia())->get('/no-existe')
            ->assertNotFound()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'error')
            ->assertJsonPath('props.status', 404)
            ->assertJsonPath('props.titulo', __('errores.404.titulo'))
            ->assertJsonPath('props.descripcion', __('errores.404.descripcion'));
    });

    it('una carga normal de una ruta inexistente también muestra la página de error', function () {
        get('/no-existe')->assertNotFound()->assertInertia(fn (Assert $p) => $p->component('error')->where('status', 404));
    });

    it('un rol sin la capacidad recibe 403 con la página de error', function () {
        ingresarComo(Usuario::factory()->lider()->create())->get('/_prueba/admin')
            ->assertForbidden()
            ->assertInertia(fn (Assert $p) => $p->component('error')->where('status', 403));
    });

    it('demasiadas solicitudes muestran la página de error 429', function () {
        get('/_prueba/limitada')->assertOk();

        get('/_prueba/limitada')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertInertia(fn (Assert $p) => $p->component('error')->where('status', 429));
    });

    it('un error inesperado muestra la página 500 sin detalles internos', function () {
        get('/_prueba/fallo')
            ->assertInternalServerError()
            ->assertInertia(fn (Assert $p) => $p->component('error')->where('status', 500))
            ->assertDontSee('detalle interno')
            ->assertDontSee('RuntimeException');
    });

    it('si la página de error no se puede armar, queda la respuesta estándar sin detalles', function () {
        // Las props compartidas funcionan en la petición y fallan al armar la página de error
        // (por ejemplo, la base de datos se cae a mitad de la petición).
        $inertia = new class extends HandleInertiaRequests
        {
            public int $llamadas = 0;

            public function share(Request $request): array
            {
                if (++$this->llamadas > 1) {
                    throw new RuntimeException('props compartidas no disponibles');
                }

                return parent::share($request);
            }
        };
        app()->instance(HandleInertiaRequests::class, $inertia);

        $llego = false;
        Route::middleware('web')->get('/_prueba/fallo-sin-pagina', function () use (&$llego) {
            $llego = true;

            throw new RuntimeException('detalle interno');
        });

        $r = get('/_prueba/fallo-sin-pagina')->assertInternalServerError()
            ->assertDontSee('detalle interno')
            ->assertDontSee('props compartidas no disponibles');

        expect($llego)->toBeTrue()
            ->and($inertia->llamadas)->toBe(2)
            ->and((string) $r->getContent())->not->toContain('data-page');
    });

    it('con APP_DEBUG=true el error inesperado muestra la página de depuración de Laravel', function () {
        config(['app.debug' => true]);

        $r = get('/_prueba/fallo')->assertInternalServerError()->assertSee('detalle interno');

        // No es la página Inertia (una vista con `page`): es el texto de la página de depuración.
        expect($r->original)->not->toBeInstanceOf(View::class);
    });

    it('la página de error tiene título y descripción en español para cada estado', function (int|string $status) {
        expect(Lang::has("errores.{$status}.titulo", 'es', false))->toBeTrue()
            ->and(Lang::has("errores.{$status}.descripcion", 'es', false))->toBeTrue();
    })->with([403, 404, 413, 419, 429, 500, 503, '4xx', '5xx']);

    it('un método no permitido (GET /logout) muestra la página de error en español', function () {
        $r = get('/logout')
            ->assertMethodNotAllowed()
            ->assertInertia(fn (Assert $p) => $p->component('error')
                ->where('status', 405)
                ->where('titulo', 'No se pudo atender la solicitud')
                ->where('descripcion', 'La solicitud no es válida. Vuelva al inicio e intente de nuevo.'));

        paginaConNonce($r);
    });

    it('un envío demasiado grande (413) muestra la página de error en español', function () {
        $r = envioDemasiadoGrande()
            ->assertStatus(413)
            ->assertInertia(fn (Assert $p) => $p->component('error')
                ->where('status', 413)
                ->where('titulo', 'Envío demasiado grande'));

        paginaConNonce($r);
    });

    it('una visita Inertia con un método no permitido recibe la página de error', function () {
        withHeaders(cabecerasInertia())->get('/logout')
            ->assertMethodNotAllowed()
            ->assertJsonPath('component', 'error')
            ->assertJsonPath('props.status', 405);
    });

    it('un error del servidor sin texto propio (502) muestra la página de error genérica', function () {
        Route::middleware('web')->get('/_prueba/502', fn () => abort(502));

        get('/_prueba/502')
            ->assertStatus(502)
            ->assertInertia(fn (Assert $p) => $p->component('error')->where('status', 502)->where('titulo', __('errores.5xx.titulo')));
    });

    it('si la página de error no se puede armar, 405 y 413 muestran la página simple en español con nonce', function (Closure $peticion, int $status, string $titulo) {
        app()->instance(HandleInertiaRequests::class, new class extends HandleInertiaRequests
        {
            public function share(Request $request): array
            {
                throw new RuntimeException('props compartidas no disponibles');
            }
        });

        /** @var TestResponse<Response> $r */
        $r = $peticion();
        $r->assertStatus($status)->assertSee($titulo)->assertDontSee('props compartidas no disponibles');

        expect((string) $r->getContent())->not->toContain('data-page');
        paginaConNonce($r);
    })->with([
        '405' => [fn () => get('/logout'), 405, 'No se pudo atender la solicitud'],
        '413' => [fn () => envioDemasiadoGrande(), 413, 'Envío demasiado grande'],
    ]);

    it('un envío desde otro sitio sin token no ejecuta la acción y vuelve a la página anterior con el aviso', function () {
        $ejecutada = false;
        Route::middleware('web')->post('/_prueba/accion', function () use (&$ejecutada) {
            $ejecutada = true;

            return 'ok';
        });
        activarCsrf();

        withSession(['_previous' => ['url' => url('/_prueba/formulario')]])
            ->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://evil.example/'])
            ->post('/_prueba/accion')
            ->assertStatus(303)
            ->assertRedirect(url('/_prueba/formulario'))
            ->assertInertiaFlash('toast', ['tipo' => 'aviso', 'mensaje' => 'La página venció. Intente de nuevo.']);

        expect($ejecutada)->toBeFalse();
    });

    it('la página vencida nunca redirige fuera de la aplicación', function (?string $anterior) {
        Route::middleware('web')->post('/_prueba/accion', fn () => 'ok');
        activarCsrf();

        withSession($anterior === null ? [] : ['_previous' => ['url' => $anterior]])
            ->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://evil.example/'])
            ->post('/_prueba/accion')
            ->assertStatus(303)
            ->assertRedirect(route('inicio'));
    })->with([
        'sin página anterior (solo Referer ajeno)' => [null],
        'página anterior de otro sitio' => ['https://evil.example/x'],
        'host que solo empieza igual' => ['http://localhost.evil.example/x'],
    ]);

    it('un envío JSON sin token responde 419 estándar', function () {
        Route::middleware('web')->post('/_prueba/accion', fn () => 'ok');
        activarCsrf();

        postJson('/_prueba/accion', [], ['Sec-Fetch-Site' => 'cross-site'])
            ->assertStatus(419)
            ->assertJsonStructure(['message'])
            ->assertJsonMissingPath('errors');
    });

    it('en JSON una ruta inexistente responde 404 con {message}', function () {
        getJson('/no-existe')->assertNotFound()->assertJsonStructure(['message'])->assertJsonMissingPath('component');
    });

    it('en JSON la validación responde 422 con {message, errors}', function () {
        postJson('/_prueba/validacion')
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['nombre']])
            ->assertJsonValidationErrors(['nombre' => 'nombre']);
    });

    it('en JSON sin sesión responde 401 con {message}', function () {
        getJson(route('inicio'))->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    });

    it('sin sesión (nunca ingresó) una carga normal va al ingreso sin aviso', function () {
        get(route('inicio'))->assertRedirect(route('login'))->assertInertiaFlashMissing('toast');
        post(route('logout'))->assertRedirect(route('login'))->assertInertiaFlashMissing('toast');
    });

    it('toda respuesta de error lleva Cache-Control no-store y las cabeceras de seguridad', function (Closure $peticion) {
        /** @var TestResponse<Response> $r */
        $r = $peticion();

        expect($r->status())->toBeGreaterThanOrEqual(400)
            ->and((string) $r->headers->get('Cache-Control'))->toContain('no-store')
            ->and($r->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
            ->and((string) $r->headers->get('Content-Security-Policy'))->toContain("default-src 'self'");
    })->with([
        '404 página' => fn () => get('/no-existe'),
        '404 JSON' => fn () => getJson('/no-existe'),
        '403 página' => fn () => ingresarComo(Usuario::factory()->lider()->create())->get('/_prueba/admin'),
        '401 JSON' => fn () => getJson(route('inicio')),
        '422 JSON' => fn () => postJson('/_prueba/validacion'),
        '500 página' => fn () => get('/_prueba/fallo'),
        '413 middleware global' => fn () => call('POST', '/login', [], [], [], ['CONTENT_LENGTH' => '999999999999']),
    ]);
});

describe('RNF Errores · sesión terminada con la app abierta (Review Focus 3)', function () {
    it('usuario desactivado: la visita Inertia va al ingreso con el aviso y limpia el historial', function () {
        $u = Usuario::factory()->create();
        $u->update(['activo' => false]);

        sesionGuardadaDe($u)->withHeaders(cabecerasInertia())->get(route('inicio'))
            ->assertRedirect(route('login'))
            ->assertInertiaFlash('toast', avisoSesionTerminada());

        paginaDeIngreso()
            ->assertJsonPath('component', 'auth/login')
            ->assertJsonPath('clearHistory', true)
            ->assertJsonPath('flash.toast', avisoSesionTerminada());
    });

    it('límite de 3 días: la visita Inertia va al ingreso con el aviso y limpia el historial', function () {
        freezeTime();

        ingresarComo(Usuario::factory()->create())
            ->withSession(['login_en' => now()->subDays(3)->subSecond()->getTimestamp()])
            ->withHeaders(cabecerasInertia())
            ->get(route('inicio'))
            ->assertRedirect(route('login'))
            ->assertInertiaFlash('toast', avisoSesionTerminada());

        paginaDeIngreso()->assertJsonPath('clearHistory', true)->assertJsonPath('flash.toast', avisoSesionTerminada());
    });

    it('contraseña cambiada en otro dispositivo: la visita Inertia va al ingreso con el aviso y limpia el historial', function () {
        $u = Usuario::factory()->create();
        $otroDispositivo = ['password_hash_web' => guardWeb()->hashPasswordForCookie($u->password)];
        $u->forceFill(['password' => 'OtraClave2026'])->save();

        sesionGuardadaDe($u, $otroDispositivo)->withHeaders(cabecerasInertia())->get(route('inicio'))
            ->assertRedirect(route('login'))
            ->assertInertiaFlash('toast', avisoSesionTerminada());

        paginaDeIngreso()->assertJsonPath('clearHistory', true)->assertJsonPath('flash.toast', avisoSesionTerminada());
    });

    it('en una visita normal (no Inertia) va al ingreso sin aviso', function () {
        $u = Usuario::factory()->create();
        $u->update(['activo' => false]);

        sesionGuardadaDe($u)->get(route('inicio'))
            ->assertRedirect(route('login'))
            ->assertInertiaFlashMissing('toast');
    });

    it('un envío Inertia (PUT) con la sesión terminada vuelve al ingreso con 303', function () {
        $u = Usuario::factory()->create();
        $u->update(['activo' => false]);

        sesionGuardadaDe($u)->withHeaders(cabecerasInertia())->put(route('clave.update'))
            ->assertStatus(303)
            ->assertRedirect(route('login'));
    });

    it('la sesión de un usuario desactivado queda invalidada: reactivarlo no la revive', function () {
        $u = Usuario::factory()->create();
        sesionGuardadaDe($u)->get(route('inicio'))->assertOk();

        $u->update(['activo' => false]);
        Auth::forgetGuards();
        get(route('inicio'))->assertRedirect(route('login'));

        $u->update(['activo' => true]);
        Auth::forgetGuards();
        get(route('inicio'))->assertRedirect(route('login'));
        assertGuest();
    });

    it('en JSON la sesión terminada responde 401 con {message}', function () {
        $u = Usuario::factory()->create();
        $u->update(['activo' => false]);

        sesionGuardadaDe($u)->getJson(route('inicio'))->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    });
});

describe('RF-AUT-04 Contraseña temporal pendiente', function () {
    it('en JSON responde 403 con {message}', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create())->getJson(route('inicio'))
            ->assertForbidden()
            ->assertExactJson(['message' => 'Debe cambiar su contraseña.']);
    });

    it('en una visita va a cambiar la contraseña', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create())->get(route('inicio'))
            ->assertRedirect(route('clave.edit'));
    });
});
