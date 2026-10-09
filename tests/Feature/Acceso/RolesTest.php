<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    Route::middleware(['web', 'auth', 'usuario.activo', 'limite.sesion', 'rol:admin'])->group(function () {
        Route::get('/_prueba/solo-admin', fn () => 'ok');
        Route::post('/_prueba/solo-admin', fn () => 'ok');
    });
    Route::middleware(['web', 'auth', 'usuario.activo', 'limite.sesion', 'rol:admin,coordinador'])->group(function () {
        Route::get('/_prueba/admin-o-coordinador', fn () => 'ok');
    });
});

it('deja pasar al rol permitido', function () {
    actingAs(Usuario::factory()->admin()->create())->getJson('/_prueba/solo-admin')->assertOk();
});

it('responde 403 en JSON a un rol no permitido (RN-05)', function () {
    actingAs(Usuario::factory()->create())->getJson('/_prueba/solo-admin')
        ->assertForbidden()->assertExactJson(['error' => 'No tiene permiso para esta acción.']);
});

it('lleva al inicio una visita de página no permitida (paridad SPA)', function () {
    actingAs(Usuario::factory()->create())->get('/_prueba/solo-admin')->assertRedirect('/');
});

it('devuelve el error al formulario en una mutación no permitida', function () {
    actingAs(Usuario::factory()->create())->from('/')->post('/_prueba/solo-admin')
        ->assertRedirect('/')->assertSessionHasErrors(['error' => 'No tiene permiso para esta acción.']);
});

it('comparte yo con los datos del usuario y su coordinador (RF-AUT-06)', function () {
    $coord = Usuario::factory()->coordinador()->create(['nombre' => 'Coordinadora Uno']);
    $lider = Usuario::factory()->lider($coord)->create(['nombre' => 'Líder Uno']);

    actingAs($lider)->get('/')->assertInertia(fn (Assert $p) => $p
        ->where('yo', [
            'id' => $lider->id,
            'codigo' => $lider->codigo,
            'nombre' => 'Líder Uno',
            'usuario' => $lider->usuario,
            'rol' => 'lider',
            'cambiar_clave' => false,
            'coordinador' => ['codigo' => $coord->codigo, 'nombre' => 'Coordinadora Uno'],
        ])
        ->where('app.nombre', config('campana.nombre')));
});

it('sin sesión yo es null y app trae el nombre (RF-SIS-02)', function () {
    config(['campana.nombre' => 'Campaña Prueba']);

    get('/login')->assertInertia(fn (Assert $p) => $p->where('yo', null)->where('app.nombre', 'Campaña Prueba'));
});

it('lleva al inicio una visita Inertia no permitida', function () {
    $version = app(HandleInertiaRequests::class)->version(Request::create('/'));

    actingAs(Usuario::factory()->create())
        ->get('/_prueba/solo-admin', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version])
        ->assertRedirect('/');
});

it('lleva al inicio un HEAD de página no permitido', function () {
    actingAs(Usuario::factory()->create())
        ->call('HEAD', '/_prueba/solo-admin', server: ['HTTP_ACCEPT' => 'text/html'])
        ->assertRedirect('/');
});

it('acepta varios roles en un mismo alias', function () {
    actingAs(Usuario::factory()->coordinador()->create())->getJson('/_prueba/admin-o-coordinador')->assertOk();
    actingAs(Usuario::factory()->create())->getJson('/_prueba/admin-o-coordinador')
        ->assertForbidden()->assertExactJson(['error' => 'No tiene permiso para esta acción.']);
});

it('no filtra la ficha del coordinador en auth.user', function () {
    $coord = Usuario::factory()->coordinador()->create();
    $lider = Usuario::factory()->lider($coord)->create();

    actingAs($lider)->get('/')->assertInertia(fn (Assert $p) => $p->missing('auth.user.coordinador')->has('yo.coordinador'));
});
