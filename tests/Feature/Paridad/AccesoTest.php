<?php

declare(strict_types=1);

use App\Models\Usuario;
use Tests\Support\Cliente;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

// Paridad con scripts/prueba.js:58-64 ("Acceso y seguridad").

it('T-002 clave errada rechazada', function () {
    Usuario::factory()->admin()->create(['usuario' => 'admin']);

    postJson('/login', ['usuario' => 'admin', 'clave' => 'mala'])
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'Usuario o contraseña incorrectos.']);
});

it('T-001 sin sesión no hay datos', function () {
    getJson('/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
    get('/')->assertRedirect('/login');
});

it('T-003 admin cambia la clave inicial y entra', function () {
    Usuario::factory()->admin()->conClaveTemporal()->create(['usuario' => 'admin', 'password' => 'Inicial123']);
    $c = new Cliente;
    $c->inertia('GET', '/login');

    $c->inertia('POST', '/login', ['usuario' => 'admin', 'clave' => 'Inicial123'])->assertRedirect('/cambiar-clave');
    $c->json('GET', '/')->assertForbidden()
        ->assertExactJson(['error' => 'Debe cambiar su contraseña.', 'codigo' => 'cambiar_clave']);
    $c->inertia('GET', '/')->assertRedirect('/cambiar-clave');

    $c->inertia('PUT', '/cuenta/clave', ['actual' => 'Inicial123', 'nueva' => 'AdminNueva2026'])->assertRedirect('/');

    expect($c->inertia('GET', '/')->json('props.yo.rol'))->toBe('admin');
});
