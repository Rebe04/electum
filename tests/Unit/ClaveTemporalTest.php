<?php

declare(strict_types=1);

use App\Services\ClaveTemporal;

// RF-AUT-07: 10 caracteres sin 0/O/1/l/I, formato xxxxx-xxxxx.

it('genera claves con el formato y el alfabeto del legado', function () {
    foreach (range(1, 200) as $_) {
        expect(ClaveTemporal::generar())->toMatch('/^[a-hjkmnp-zA-HJKMNP-Z2-9]{5}-[a-hjkmnp-zA-HJKMNP-Z2-9]{5}$/');
    }
});

it('no repite claves', function () {
    $claves = array_map(fn () => ClaveTemporal::generar(), range(1, 200));

    expect(array_unique($claves))->toHaveCount(200);
});

it('usa el alfabeto sin caracteres confusos', function () {
    expect(ClaveTemporal::ALFABETO)->toHaveLength(54)
        ->and(array_intersect(str_split(ClaveTemporal::ALFABETO), ['0', 'O', '1', 'l', 'I']))->toBeEmpty();
});
