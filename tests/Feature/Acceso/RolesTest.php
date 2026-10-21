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
    'admin' => ['admin', ['registrar' => true, 'supervisar' => true, 'administrar' => true, 'reportar-e14' => false, 'encuestar' => false, 'operar-almacen' => true, 'ver-todo' => true, 'solo-lectura' => false]],
    'coordinador' => ['coordinador', ['registrar' => true, 'supervisar' => true, 'administrar' => false, 'reportar-e14' => false, 'encuestar' => false, 'operar-almacen' => false, 'ver-todo' => false, 'solo-lectura' => false]],
    'lider' => ['lider', ['registrar' => true, 'supervisar' => false, 'administrar' => false, 'reportar-e14' => false, 'encuestar' => false, 'operar-almacen' => false, 'ver-todo' => false, 'solo-lectura' => false]],
    'testigo' => ['testigo', ['registrar' => false, 'supervisar' => false, 'administrar' => false, 'reportar-e14' => true, 'encuestar' => false, 'operar-almacen' => false, 'ver-todo' => false, 'solo-lectura' => false]],
    'encuestador' => ['encuestador', ['registrar' => false, 'supervisar' => false, 'administrar' => false, 'reportar-e14' => false, 'encuestar' => true, 'operar-almacen' => false, 'ver-todo' => false, 'solo-lectura' => false]],
    'almacenista' => ['almacenista', ['registrar' => false, 'supervisar' => false, 'administrar' => false, 'reportar-e14' => false, 'encuestar' => false, 'operar-almacen' => true, 'ver-todo' => false, 'solo-lectura' => false]],
    'candidato' => ['candidato', ['registrar' => false, 'supervisar' => false, 'administrar' => false, 'reportar-e14' => false, 'encuestar' => false, 'operar-almacen' => false, 'ver-todo' => true, 'solo-lectura' => true]],
]);

it('los gates dan la matriz de capacidades por rol', function (string $rol, array $esperado) {
    // El testigo reporta con su testigo activo enlazado (RF-DIA-01).
    $usuario = $rol === 'testigo' ? testigoQueReporta() : Usuario::factory()->{$rol}()->create();

    foreach (AppServiceProvider::CAPACIDADES as $gate) {
        expect(Gate::forUser($usuario)->allows($gate))->toBe($esperado[$gate], $gate);
    }
})->with('matriz de gates');

it('can:administrar deja pasar al administrador', function () {
    ingresarComo(Usuario::factory()->admin()->create())->get('/_prueba/admin')->assertOk();
});

it('can:administrar responde 403 a un rol sin la capacidad (RN-05)', function (string $rol) {
    ingresarComo(Usuario::factory()->{$rol}()->create())->get('/_prueba/admin')->assertForbidden();
})->with(['lider', 'encuestador']);

it('la contraseña temporal gana a can: (RF-AUT-04)', function () {
    ingresarComo(Usuario::factory()->testigo()->conClaveTemporal()->create())
        ->get('/_prueba/admin')->assertRedirect(route('clave.edit'));
});
