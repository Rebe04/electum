<?php

declare(strict_types=1);

use App\Models\Usuario;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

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
