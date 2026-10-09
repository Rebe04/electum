<?php

declare(strict_types=1);

use App\Models\Usuario;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

beforeEach(function () {
    Route::middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada', 'can:administrar'])
        ->get('/_prueba/admin', fn () => 'ok');
});

dataset('matriz de gates', [
    'admin' => ['admin', ['registrar' => true, 'supervisar' => true, 'administrar' => true, 'reportar-e14' => false]],
    'coordinador' => ['coordinador', ['registrar' => true, 'supervisar' => true, 'administrar' => false, 'reportar-e14' => false]],
    'lider' => ['lider', ['registrar' => true, 'supervisar' => false, 'administrar' => false, 'reportar-e14' => false]],
    'testigo' => ['testigo', ['registrar' => false, 'supervisar' => false, 'administrar' => false, 'reportar-e14' => true]],
]);

it('los gates dan la matriz de capacidades por rol', function (string $rol, array $esperado) {
    $usuario = Usuario::factory()->{$rol}()->create();

    foreach (AppServiceProvider::CAPACIDADES as $gate) {
        expect(Gate::forUser($usuario)->allows($gate))->toBe($esperado[$gate], $gate);
    }
})->with('matriz de gates');

it('can:administrar deja pasar al administrador', function () {
    ingresarComo(Usuario::factory()->admin()->create())->get('/_prueba/admin')->assertOk();
});

it('can:administrar responde 403 a un rol sin la capacidad (RN-05)', function () {
    ingresarComo(Usuario::factory()->lider()->create())->get('/_prueba/admin')->assertForbidden();
});

it('la contraseña temporal gana a can: (RF-AUT-04)', function () {
    ingresarComo(Usuario::factory()->testigo()->conClaveTemporal()->create())
        ->get('/_prueba/admin')->assertRedirect(route('clave.edit'));
});

it('comparte yo con los datos del usuario y su coordinador (RF-AUT-06)', function () {
    $coord = Usuario::factory()->coordinador()->create(['nombre' => 'Coordinadora Uno']);
    $lider = Usuario::factory()->lider($coord)->create(['nombre' => 'Líder Uno']);

    ingresarComo($lider)->get('/')->assertInertia(fn (Assert $p) => $p
        ->where('yo', [
            'id' => $lider->id,
            'codigo' => $lider->codigo,
            'nombre' => 'Líder Uno',
            'usuario' => $lider->usuario,
            'rol' => 'lider',
            'cambiar_clave' => false,
            'coordinador' => ['codigo' => $coord->codigo, 'nombre' => 'Coordinadora Uno'],
        ])
        ->where('app.nombre', config('app.name')));
});

it('sin sesión yo es null y app trae el nombre (RF-SIS-02)', function () {
    config(['app.name' => 'Campaña Prueba']);

    get('/login')->assertInertia(fn (Assert $p) => $p->where('yo', null)->where('app.nombre', 'Campaña Prueba'));
});

it('no filtra la ficha del coordinador en auth.user', function () {
    $coord = Usuario::factory()->coordinador()->create();
    $lider = Usuario::factory()->lider($coord)->create();

    ingresarComo($lider)->get('/')->assertInertia(fn (Assert $p) => $p->missing('auth.user.coordinador')->has('yo.coordinador'));
});
