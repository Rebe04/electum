<?php

declare(strict_types=1);

use App\Enums\Rol;

it('asigna el prefijo de código de cada rol', function (Rol $rol, string $prefijo) {
    expect($rol->prefijo())->toBe($prefijo);
})->with([
    [Rol::Lider, 'L'],
    [Rol::Coordinador, 'C'],
    [Rol::Admin, 'A'],
    [Rol::Testigo, 'T'],
    [Rol::Encuestador, 'E'],
]);

it('considera supervisores solo al admin y al coordinador', function () {
    expect(Rol::Admin->esSupervisor())->toBeTrue()
        ->and(Rol::Coordinador->esSupervisor())->toBeTrue()
        ->and(Rol::Lider->esSupervisor())->toBeFalse()
        ->and(Rol::Testigo->esSupervisor())->toBeFalse()
        ->and(Rol::Encuestador->esSupervisor())->toBeFalse();
});

it('muestra la etiqueta en español', function () {
    expect(Rol::Lider->etiqueta())->toBe('Líder')
        ->and(Rol::Admin->etiqueta())->toBe('Administrador')
        ->and(Rol::Encuestador->etiqueta())->toBe('Encuestador');
});
