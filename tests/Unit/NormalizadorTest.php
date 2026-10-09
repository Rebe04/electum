<?php

declare(strict_types=1);

use App\Support\Normalizador;

// RN-06, RN-07 y encabezados de importación (RF-IMP).

it('normaliza la cédula', function (mixed $entrada, string $esperada) {
    expect(Normalizador::cedula($entrada))->toBe($esperada);
})->with([
    ['1.122.334.455', '1122334455'],
    ['0012', '12'],
    ['0000', '0'],
    [' 1 122-334,455 ', '1122334455'],
    [1122334455, '1122334455'],
    ["12\u{00A0}345", '12345'],
    ['12a45', '12a45'],
    [null, ''],
]);

it('normaliza el teléfono', function (mixed $entrada, ?string $esperado) {
    expect(Normalizador::telefono($entrada))->toBe($esperado);
})->with([
    ['310 555 1234', '3105551234'],
    ['+57 300 123 4567', '3001234567'],
    ['(57) 300-123.4567', '3001234567'],
    ['573001234', '573001234'],
    ['57 1234567', '571234567'],
    ['', null],
    [null, null],
]);

it('normaliza encabezados de importación sin tildes ni signos', function (string $entrada, string $esperado) {
    expect(Normalizador::encabezado($entrada))->toBe($esperado);
})->with([
    ['Cédula', 'cedula'],
    ['  Número de   Teléfono ', 'numero de telefono'],
    ['Número de teléfono', 'numero de telefono'],
    ['C.C.', 'c c'],
    ['MUNICIPIO (donde vota)', 'municipio donde vota'],
    ['Peñol', 'penol'],
]);
