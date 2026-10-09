<?php

declare(strict_types=1);

use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Tests\Support\Cliente;

use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;

// Acceso y seguridad.

it('T-002 clave errada rechazada', function () {
    Usuario::factory()->admin()->create(['usuario' => 'admin']);

    post(route('login.store'), ['usuario' => 'admin', 'password' => 'mala'])
        ->assertInvalid(['usuario' => __('auth.failed')]);

    assertGuest();
});

it('T-001 sin sesión no hay datos', function () {
    getJson('/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
    get('/')->assertRedirect('/login');
});

it('T-003 admin cambia la clave inicial y entra', function () {
    Usuario::factory()->admin()->conClaveTemporal()->create(['usuario' => 'admin', 'password' => 'Inicial123']);
    $c = new Cliente;
    $c->inertia('GET', '/login');

    $c->inertia('POST', '/login', ['usuario' => 'admin', 'password' => 'Inicial123'])->assertRedirect('/');
    $c->json('GET', '/')->assertForbidden()
        ->assertExactJson(['error' => 'Debe cambiar su contraseña.', 'codigo' => 'cambiar_clave']);
    $c->inertia('GET', '/')->assertRedirect('/cambiar-clave');

    $c->inertia('PUT', '/cuenta/clave', [
        'current_password' => 'Inicial123',
        'password' => 'AdminNueva2026',
        'password_confirmation' => 'AdminNueva2026',
    ])->assertRedirect('/');

    expect($c->inertia('GET', '/')->json('props.yo.rol'))->toBe('admin');
});

it('T-004 petición desde otro sitio bloqueada', function () {
    Usuario::factory()->create(['usuario' => 'L-001']);
    $c = (new Cliente)->ingresar('L-001', UsuarioFactory::CLAVE);

    // En pruebas Laravel omite la verificación CSRF; aquí se activa la real.
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    $c->json('POST', '/logout', [], ['Origin' => 'https://malicioso.com', 'Sec-Fetch-Site' => 'cross-site'])
        ->assertForbidden()->assertExactJson(['error' => 'Origen no permitido.']);

    $c->json('POST', '/logout', [], ['Sec-Fetch-Site' => 'same-origin'])->assertRedirect('/login');
});
