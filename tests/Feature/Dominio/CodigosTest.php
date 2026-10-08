<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Exceptions\ErrorNegocio;
use App\Models\Usuario;
use App\Services\Codigos;

// RF-USU-01 — legado: routes/usuarios.js:15.

it('empieza en 001 cuando no hay códigos del rol', function () {
    expect(Codigos::siguiente(Rol::Coordinador))->toBe('C-001')
        ->and(Codigos::siguiente(Rol::Testigo))->toBe('T-001');
});

it('toma el mayor sufijo existente, sin distinguir mayúsculas', function () {
    Usuario::factory()->lider()->create(['codigo' => 'L-001']);
    Usuario::factory()->lider()->create(['codigo' => 'L-009']);
    Usuario::factory()->lider()->create(['codigo' => 'l-010']);
    Usuario::factory()->lider()->create(['codigo' => 'LIDER-50']);
    Usuario::factory()->coordinador()->create(['codigo' => 'C-200']);

    expect(Codigos::siguiente(Rol::Lider))->toBe('L-011');
});

it('considera los códigos del mismo lote', function () {
    Usuario::factory()->lider()->create(['codigo' => 'L-003']);

    expect(Codigos::siguiente(Rol::Lider, ['L-004', 'L-007']))->toBe('L-008');
});

it('lee el sufijo como parseInt de JavaScript', function () {
    Usuario::factory()->lider()->create(['codigo' => 'L-012A']);
    Usuario::factory()->lider()->create(['codigo' => 'L-ABC']);

    expect(Codigos::siguiente(Rol::Lider))->toBe('L-013');
});

it('valida y pasa a mayúsculas el código ingresado', function () {
    expect(Codigos::validar(' l-002 '))->toBe('L-002')
        ->and(fn () => Codigos::validar('L 002'))
        ->toThrow(ErrorNegocio::class, 'El código solo puede tener letras, números y guiones (máximo 20).');
});
