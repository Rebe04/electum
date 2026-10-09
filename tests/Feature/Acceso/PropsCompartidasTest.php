<?php

declare(strict_types=1);

use App\Models\Usuario;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

it('comparte auth.user mínimo para el layout provisional (R23)', function () {
    $u = Usuario::factory()->create();

    ingresarComo($u)->get('/')->assertInertia(fn (Assert $p) => $p->where('auth.user', [
        'id' => $u->id,
        'name' => $u->nombre,
        'email' => $u->usuario,
        'avatar' => null,
    ]));
});

it('no expone datos sensibles en auth.user', function () {
    $u = Usuario::factory()->create();

    ingresarComo($u)->get('/')->assertInertia(fn (Assert $p) => $p
        ->missing('auth.user.cedula')
        ->missing('auth.user.telefono')
        ->missing('auth.user.intentos_fallidos')
        ->missing('auth.user.password'));
});

it('auth.user es null para el invitado', function () {
    get('/login')->assertInertia(fn (Assert $p) => $p->where('auth.user', null));
});

it('comparte auth.can con las capacidades del líder', function () {
    ingresarComo(Usuario::factory()->lider()->create())->get('/')->assertInertia(fn (Assert $p) => $p
        ->where('auth.can', ['registrar' => true, 'supervisar' => false, 'administrar' => false, 'reportar-e14' => false]));
});

it('auth.can es vacío para el invitado', function () {
    get('/login')->assertInertia(fn (Assert $p) => $p->where('auth.can', []));
});
