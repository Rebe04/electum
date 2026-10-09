<?php

declare(strict_types=1);

use App\Models\Usuario;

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
