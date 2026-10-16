<?php

declare(strict_types=1);

use App\Actions\Usuarios\GenerarCodigo;
use App\Enums\Rol;
use App\Models\Usuario;

// RF-USU-01.

it('empieza en 001 cuando no hay códigos del rol', function () {
    expect(app(GenerarCodigo::class)->handle(Rol::Lider))->toBe('L-001')
        ->and(app(GenerarCodigo::class)->handle(Rol::Coordinador))->toBe('C-001')
        ->and(app(GenerarCodigo::class)->handle(Rol::Testigo))->toBe('T-001');
});

it('toma el mayor sufijo existente del prefijo del rol', function () {
    Usuario::factory()->lider()->create(['codigo' => 'L-001']);
    Usuario::factory()->lider()->create(['codigo' => 'L-009']);
    Usuario::factory()->lider()->create(['codigo' => 'l-010']);
    Usuario::factory()->lider()->create(['codigo' => 'LIDER-50']);
    Usuario::factory()->coordinador()->create(['codigo' => 'C-200']);

    expect(app(GenerarCodigo::class)->handle(Rol::Lider))->toBe('L-011');
});

it('numera a los encuestadores con su propio prefijo E (RF-USU-03)', function () {
    Usuario::factory()->lider()->create(['codigo' => 'L-007']);

    expect(app(GenerarCodigo::class)->handle(Rol::Encuestador))->toBe('E-001');

    Usuario::factory()->encuestador()->create(['codigo' => 'E-001']);

    expect(app(GenerarCodigo::class)->handle(Rol::Encuestador))->toBe('E-002');
});

it('no repite un usuario de ingreso que conserva un código anterior', function () {
    // L-001 cambió su código a ZONA-1, pero sigue ingresando como "L-001" (RF-USU-05).
    Usuario::factory()->lider()->create(['codigo' => 'ZONA-1', 'usuario' => 'l-001']);

    expect(app(GenerarCodigo::class)->handle(Rol::Lider))->toBe('L-002');
});

it('considera los códigos reservados del mismo lote', function () {
    Usuario::factory()->lider()->create(['codigo' => 'L-001']);
    Usuario::factory()->lider()->create(['codigo' => 'L-009']);

    expect(app(GenerarCodigo::class)->handle(Rol::Lider, ['L-010']))->toBe('L-011')
        ->and(app(GenerarCodigo::class)->handle(Rol::Lider, ['L-004', 'c-020']))->toBe('L-010');
});

it('cuenta los dígitos iniciales del sufijo e ignora los sufijos sin número', function () {
    Usuario::factory()->lider()->create(['codigo' => 'L-012A']);
    Usuario::factory()->lider()->create(['codigo' => 'L-ABC']);

    expect(app(GenerarCodigo::class)->handle(Rol::Lider))->toBe('L-013');
});
