<?php

declare(strict_types=1);

use App\Actions\Usuarios\GenerarClaveTemporal;

// RF-AUT-07: 10 caracteres sin 0/O/1/l/I, formato xxxxx-xxxxx.

it('genera claves con el formato y el alfabeto previstos', function () {
    foreach (range(1, 200) as $_) {
        expect((new GenerarClaveTemporal)->handle())->toMatch('/^[a-hjkmnp-zA-HJKMNP-Z2-9]{5}-[a-hjkmnp-zA-HJKMNP-Z2-9]{5}$/');
    }
});

it('no repite claves', function () {
    $claves = array_map(fn () => (new GenerarClaveTemporal)->handle(), range(1, 200));

    expect(array_unique($claves))->toHaveCount(200);
});

it('usa el alfabeto sin caracteres confusos', function () {
    expect(GenerarClaveTemporal::ALFABETO)->toHaveLength(54)
        ->and(array_intersect(str_split(GenerarClaveTemporal::ALFABETO), ['0', 'O', '1', 'l', 'I']))->toBeEmpty();
});
