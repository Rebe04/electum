<?php

declare(strict_types=1);

use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Tests\Support\Cliente;

it('T-105 usuario desactivado pierde la sesión al instante', function () {
    $u = Usuario::factory()->create();
    $c = new Cliente;
    $c->inertia('POST', '/login', ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])->assertRedirect('/');
    $c->json('GET', '/')->assertOk();

    $u->update(['activo' => false]);

    $c->json('GET', '/')->assertUnauthorized()
        ->assertExactJson(['error' => 'Su sesión terminó. Ingrese de nuevo.', 'codigo' => 'sesion']);
});
