<?php

declare(strict_types=1);

use App\Support\Mapas;
use App\Support\Mapas\Ubicador;

function ubicadorSanMartin(): Ubicador
{
    $ubicador = Ubicador::de(app(Mapas::class), 'Meta', 'San Martín');
    expect($ubicador)->not->toBeNull();

    return $ubicador;
}

describe('RF-MAP-03 · Coincidencia de nombres barrio ↔ zona (en el servidor)', function () {
    it('iguala mayúsculas, prefijos y artículos', function (string $nombre) {
        expect(ubicadorSanMartin()->ubicar($nombre))->toBe(['nivel' => 'barrios', 'zona' => 'El Libertador']);
    })->with(['Barrio El Libertador', 'libertador', 'EL LIBERTADOR', 'B. El Libertador', 'Br Libertador']);

    it('usa los alias del archivo de mapa', function (string $nombre, string $zona) {
        expect(ubicadorSanMartin()->ubicar($nombre))->toBe(['nivel' => 'barrios', 'zona' => $zona]);
    })->with([
        ['Cuarto Centenario', 'IV Centenario'],
        ['4 Centenario', 'IV Centenario'],
        ['Barrio 11 de Noviembre', 'Once de Noviembre'],
    ]);

    it('un nombre que empieza por Vereda o Vda va a las veredas', function (string $nombre) {
        expect(ubicadorSanMartin()->ubicar($nombre))->toBe(['nivel' => 'veredas', 'zona' => 'La Castañeda']);
    })->with(['Vereda La Castañeda', 'Vda. La Castañeda', 'vda castañeda', 'La Castañeda']);

    it('si el nivel preferido no lo tiene, busca en el otro', function () {
        expect(ubicadorSanMartin()->ubicar('Vereda El Prado'))->toBe(['nivel' => 'barrios', 'zona' => 'El Prado'])
            ->and(ubicadorSanMartin()->ubicar('Altamira'))->toBe(['nivel' => 'veredas', 'zona' => 'Altamira']);
    });

    it('un nombre sin coincidencia queda sin ubicar', function () {
        expect(ubicadorSanMartin()->ubicar('Barrio Inventado'))->toBeNull()
            ->and(ubicadorSanMartin()->ubicar('Canaima II'))->toBeNull();
    });

    it('un municipio sin archivo de mapa no tiene ubicador', function () {
        expect(Ubicador::de(app(Mapas::class), 'Meta', 'Granada'))->toBeNull();
    });
});
