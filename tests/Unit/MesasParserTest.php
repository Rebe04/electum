<?php

declare(strict_types=1);

use App\Exceptions\ErrorNegocio;
use App\Support\MesasParser;

// RF-TES-02 — legado: routes/testigos.js:17.

it('lee mesas sueltas y rangos, ordenadas y sin repetidos', function (string $entrada, array $esperadas) {
    expect(MesasParser::leer($entrada))->toBe($esperadas);
})->with([
    ['1, 2, 5-7', [1, 2, 5, 6, 7]],
    ['7;3 3,1', [1, 3, 7]],
    ['  ', []],
    ['4-4', [4]],
]);

it('rechaza con los mensajes literales del legado', function (string $entrada, ?int $puesto, string $mensaje) {
    expect(fn () => MesasParser::leer($entrada, $puesto))->toThrow(ErrorNegocio::class, $mensaje);
})->with([
    ['1, a', null, 'Mesas: "a" no es válido. Use números separados por coma, por ejemplo 1, 2, 5-7.'],
    ['1000', null, 'Mesas: "1000" no es válido. Use números separados por coma, por ejemplo 1, 2, 5-7.'],
    ['0', null, 'Mesas: el rango "0" no es válido.'],
    ['7-5', null, 'Mesas: el rango "7-5" no es válido.'],
    ['1-62', null, 'Mesas: el rango "1-62" no es válido.'],
    ['1-61', null, 'Demasiadas mesas para un solo testigo.'],
    ['1-30, 40-70', null, 'Demasiadas mesas para un solo testigo.'],
    ['3, 12', 10, 'Este puesto tiene 10 mesas. Revise los números de mesa.'],
]);

it('acepta hasta 60 mesas y respeta el total del puesto', function () {
    expect(MesasParser::leer('1-60'))->toHaveCount(60)
        ->and(MesasParser::leer('9, 10', 10))->toBe([9, 10]);
});

it('escribe la forma canónica', function () {
    expect(MesasParser::escribir([1, 2, 5]))->toBe('1, 2, 5')
        ->and(MesasParser::escribir([]))->toBeNull();
});
