<?php

declare(strict_types=1);

use App\Models\Usuario;

describe('RF-SIS-07 Pantalla de inicio', function () {
    it('lleva a la primera pantalla del menú del rol; el líder entra a Registrar (MEJORA-07)', function (string $rol, string $destino) {
        registrarPantallasDelMenu();

        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('inicio'))->assertRedirect($destino);
    })->with([
        'admin' => ['admin', '/inicio'],
        'coordinador' => ['coordinador', '/inicio'],
        'soporte' => ['soporte', '/inicio'],
        'lider' => ['lider', '/registrar'],
        'testigo' => ['testigo', '/mesas'],
        'encuestador' => ['encuestador', '/cuenta'],
    ]);

    it('sin pantallas construidas lleva a Mi cuenta', function () {
        // Mis mesas del testigo aún no existe (F12).
        ingresarComo(Usuario::factory()->testigo()->create())->get(route('inicio'))->assertRedirect('/cuenta');
    });

    it('con la contraseña temporal pendiente lleva a cambiarla', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create())->get(route('inicio'))
            ->assertRedirect(route('clave.edit'));
    });
});
