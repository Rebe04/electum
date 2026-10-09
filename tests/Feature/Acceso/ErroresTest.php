<?php

declare(strict_types=1);

use App\Exceptions\ErrorNegocio;
use App\Exceptions\Respuestas;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\Support\Cliente;

use function Pest\Laravel\call;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

final class MiddlewareQueCorta
{
    public function handle(Request $request, Closure $next): never
    {
        throw new HttpResponseException(response()->json(['x' => 1], 429));
    }
}

beforeEach(function () {
    Route::middleware('web')->group(function () {
        Route::post('/_prueba/negocio', fn () => throw new ErrorNegocio('Ya existe.', 409, 'duplicado'));
        Route::get('/_prueba/negocio', fn () => throw new ErrorNegocio('Registro no encontrado.', 404));
        Route::get('/_prueba/fallo', fn () => throw new RuntimeException('detalle interno'));
        Route::post('/_prueba/validacion', fn (Request $r) => $r->validate(
            ['nombre' => 'required'],
            ['nombre.required' => 'El campo "Nombre" es obligatorio.'],
        ));
        Route::post('/_prueba/token', fn () => throw new TokenMismatchException);
        Route::get('/_prueba/prohibido', fn () => abort(403));
        Route::get('/_prueba/respuesta', fn () => 'ok')->middleware(MiddlewareQueCorta::class);
        Route::get('/_prueba/a', fn () => 'a');
        Route::inertia('/_prueba/b', 'auth/login', ['mensaje' => null]);
    });
});

it('responde un error de negocio en JSON con status y código', function () {
    $r = postJson('/_prueba/negocio')
        ->assertStatus(409)
        ->assertExactJson(['error' => 'Ya existe.', 'codigo' => 'duplicado']);

    expect((string) $r->headers->get('Cache-Control'))->toContain('no-store');
});

it('devuelve el error de negocio al formulario bajo la clave del código', function () {
    from('/_prueba/a')->post('/_prueba/negocio')
        ->assertRedirect('/_prueba/a')
        ->assertSessionHasErrors(['duplicado' => 'Ya existe.']);
});

it('vuelve a la página de la visita Inertia aunque no haya Referer (no-referrer)', function () {
    $c = new Cliente;
    $c->pagina('/_prueba/a');
    $c->inertia('GET', '/_prueba/b')->assertOk();

    expect((string) $c->inertia('POST', '/_prueba/negocio')->headers->get('Location'))->toEndWith('/_prueba/b');
});

it('muestra el mensaje de negocio como texto en una carga de página', function () {
    get('/_prueba/negocio')->assertNotFound()->assertSee('Registro no encontrado.');
});

it('responde 404 con el texto del legado para rutas inexistentes en JSON', function () {
    getJson('/no-existe')->assertNotFound()->assertExactJson(['error' => 'Recurso no encontrado.']);
});

it('oculta el detalle de errores inesperados en JSON (RN-17)', function () {
    config(['app.debug' => false]);

    getJson('/_prueba/fallo')->assertStatus(500)->assertExactJson(['error' => Respuestas::ERROR_INESPERADO]);
});

it('responde la validación JSON con 400 y el primer mensaje', function () {
    postJson('/_prueba/validacion')->assertStatus(400)
        ->assertExactJson(['error' => 'El campo "Nombre" es obligatorio.']);
});

it('rechaza cuerpos demasiado grandes con 413', function () {
    call('POST', '/_prueba/negocio', [], [], [], ['CONTENT_LENGTH' => '999999999999', 'HTTP_ACCEPT' => 'application/json'])
        ->assertStatus(413)
        ->assertExactJson(['error' => 'La solicitud es demasiado grande.']);
});

it('sin sesión responde 401 con código sesion en JSON', function () {
    getJson('/')->assertUnauthorized()
        ->assertExactJson(['error' => 'Su sesión terminó. Ingrese de nuevo.', 'codigo' => 'sesion']);
});

it('sin sesión una carga completa va al login sin mensaje', function () {
    get('/')->assertRedirect('/login')->assertSessionMissing('mensaje');
});

it('sin sesión una visita Inertia va al login con el mensaje', function () {
    $c = new Cliente;
    $c->inertia('GET', '/')->assertRedirect('/login');

    expect($c->inertia('GET', '/login')->json('props.mensaje'))->toBe('Su sesión terminó. Ingrese de nuevo.');
});

it('conserva la respuesta de una HttpResponseException lanzada desde un middleware', function () {
    config(['app.debug' => false]);

    getJson('/_prueba/respuesta')->assertStatus(429)->assertExactJson(['x' => 1]);
});

it('trata HEAD como una carga de página para errores de negocio', function () {
    call('HEAD', '/_prueba/negocio')->assertNotFound();
});

it('convierte el token CSRF inválido en 403 Origen no permitido', function () {
    postJson('/_prueba/token')->assertForbidden()->assertExactJson(['error' => 'Origen no permitido.']);
});

it('responde 403 JSON con el texto de permiso', function () {
    getJson('/_prueba/prohibido')->assertForbidden()->assertExactJson(['error' => 'No tiene permiso para esta acción.']);
});

it('responde 405 JSON como recurso no encontrado', function () {
    putJson('/_prueba/a')->assertStatus(405)->assertExactJson(['error' => 'Recurso no encontrado.']);
});
