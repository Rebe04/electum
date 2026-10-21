<?php

declare(strict_types=1);

use App\Models\Usuario;

describe('RF-SIS-07 Pantalla de inicio', function () {
    it('lleva a la primera pantalla del menú del rol; el líder entra a Registrar (MEJORA-07)', function (string $rol, string $destino) {

        $usuario = $rol === 'testigo' ? testigoQueReporta() : Usuario::factory()->{$rol}()->create();

        ingresarComo($usuario)->get(route('inicio'))->assertRedirect($destino);
    })->with([
        'admin' => ['admin', '/inicio'],
        'coordinador' => ['coordinador', '/inicio'],
        'soporte' => ['soporte', '/inicio'],
        'lider' => ['lider', '/registrar'],
        'testigo' => ['testigo', '/mesas'],
        'encuestador' => ['encuestador', '/mis-barrios'],
        'almacenista' => ['almacenista', '/almacen'],
        'coordinador de agenda' => ['coordinadorAgenda', '/agenda'],
        'candidato' => ['candidato', '/inicio'],
    ]);

    it('un testigo sin testigo activo enlazado va a Mi cuenta (RF-DIA-01)', function () {
        ingresarComo(Usuario::factory()->testigo()->create())->get(route('inicio'))->assertRedirect('/cuenta');
    });

    it('con la contraseña temporal pendiente lleva a cambiarla', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create())->get(route('inicio'))
            ->assertRedirect(route('clave.edit'));
    });
});
