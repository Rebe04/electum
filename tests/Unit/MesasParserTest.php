<?php

declare(strict_types=1);

use App\Exceptions\MesasInvalidas;
use App\Support\MesasParser;

// RF-TES-02.

it('lee mesas sueltas y rangos, ordenadas y sin repetidos', function (string $entrada, array $esperadas) {
    expect(MesasParser::leer($entrada, null))->toBe($esperadas);
})->with([
    ['1, 2, 5-7', [1, 2, 5, 6, 7]],
    ['7;3 3,1', [1, 3, 7]],
    ['  ', []],
    ['4-4', [4]],
]);

it('rechaza con la clave de traducción', function (string $entrada, ?int $puesto, string $clave) {
    try {
        MesasParser::leer($entrada, $puesto);
        $lanzo = null;
    } catch (InvalidArgumentException $e) {
        $lanzo = $e;
    }

    expect($lanzo)->toBeInstanceOf(MesasInvalidas::class)->and($lanzo?->getMessage())->toBe($clave);
})->with([
    ['1, a', null, 'mesas.no_valida'],
    ['1000', null, 'mesas.no_valida'],
    ['0', null, 'mesas.rango'],
    ['7-5', null, 'mesas.rango'],
    ['1-62', null, 'mesas.rango'],
    ['1-61', null, 'mesas.demasiadas'],
    ['1-30, 40-70', null, 'mesas.demasiadas'],
    ['3, 12', 10, 'mesas.puesto'],
]);

it('acepta hasta 60 mesas y respeta el total del puesto', function () {
    expect(MesasParser::leer('1-60', null))->toHaveCount(60)
        ->and(MesasParser::leer('9, 10', 10))->toBe([9, 10]);
});

it('escribe la forma canónica', function () {
    expect(MesasParser::escribir([1, 2, 5]))->toBe('1, 2, 5')
        ->and(MesasParser::escribir([]))->toBe('');
});
