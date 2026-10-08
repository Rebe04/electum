<?php

declare(strict_types=1);

use App\Support\Normalizador;

// Casos del legado: util.js:84-112 y scripts/prueba.js.

it('normaliza la cédula como el legado', function (mixed $entrada, string $esperada) {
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

it('normaliza el teléfono como el legado', function (mixed $entrada, ?string $esperado) {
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

it('colapsa espacios y recorta el texto', function (mixed $entrada, ?string $esperado) {
    expect(Normalizador::texto($entrada))->toBe($esperado);
})->with([
    ['  María   Fernanda  López ', 'María Fernanda López'],
    ["Vereda\tLa\nCastañeda", 'Vereda La Castañeda'],
    ["\u{00A0}Centro\u{FEFF}", 'Centro'],
    ['   ', null],
    [null, null],
    [0, '0'],
]);

it('normaliza encabezados de importación sin tildes ni signos', function (string $entrada, string $esperado) {
    expect(Normalizador::norm($entrada))->toBe($esperado);
})->with([
    ['Cédula', 'cedula'],
    ['  Número de   Teléfono ', 'numero de telefono'],
    ['C.C.', 'c c'],
    ['MUNICIPIO (donde vota)', 'municipio donde vota'],
    ['Peñol', 'penol'],
]);
