<?php

declare(strict_types=1);

use App\Support\Mapas;
use App\Support\Mapas\Trazado;

describe('RF-MAP-03 · normalización de nombres', function () {
    it('iguala mayúsculas, tildes, signos, un prefijo y un artículo', function (string $nombre, string $esperado) {
        expect(Mapas::normalizar($nombre))->toBe($esperado);
    })->with([
        ['Barrio El Libertador', 'libertador'],
        ['libertador', 'libertador'],
        ['EL LIBERTADOR', 'libertador'],
        ['Vereda La Castañeda', 'castaneda'],
        ['Vda. La Castañeda', 'castaneda'],
        ['B. El Prado', 'prado'],
        ['Urb.  Villa   Luz ', 'villa luz'],
        ['Gualas-Bajo Humadea', 'gualas bajo humadea'],
        ['Félix María Durán', 'felix maria duran'],
        ['IV Centenario', 'iv centenario'],
        ['Barrio Barrio Nuevo', 'barrio nuevo'],
        ['El La Prueba', 'la prueba'],
        ['Barrio', 'barrio'],
        ['Los', 'los'],
    ]);
});

describe('RF-MAP-04 · nombres de archivo', function () {
    it('quita tildes, pasa a minúsculas y cambia espacios y signos por guiones', function (string $texto, string $esperado) {
        expect(Mapas::archivo($texto))->toBe($esperado);
    })->with([
        ['San Martín', 'san-martin'],
        ['Bogotá D.C.', 'bogota-d-c'],
        ['Meta', 'meta'],
        ['Archipiélago de San Andrés, Providencia y Santa Catalina', 'archipielago-de-san-andres-providencia-y-santa-catalina'],
    ]);
});

describe('doc 04 §7.2 · trazados', function () {
    it('lee pares tras M, L, H, V y varios contornos', function () {
        $trazado = Trazado::leer('M0,0 10,0L10,10H0V0Z M20,20 30,20 30,30Z');

        expect($trazado->contornos)->toBe([
            [[0.0, 0.0], [10.0, 0.0], [10.0, 10.0], [0.0, 10.0], [0.0, 0.0]],
            [[20.0, 20.0], [30.0, 20.0], [30.0, 30.0]],
        ]);
    });

    it('dice si un punto está dentro con la regla par-impar', function () {
        $dona = Trazado::leer('M0,0H100V100H0Z M25,25H75V75H25Z');

        expect($dona->contiene(10, 10))->toBeTrue()
            ->and($dona->contiene(50, 50))->toBeFalse()
            ->and($dona->contiene(150, 50))->toBeFalse();
    });

    it('rechaza números sueltos al final', function () {
        Trazado::leer('M0,0 10,0 10Z');
    })->throws(InvalidArgumentException::class);

    it('rechaza un trazado vacío o que no empieza por M', function (string $d) {
        Trazado::leer($d);
    })->with(['', 'L0,0 10,0 10,10Z', 'Z'])->throws(InvalidArgumentException::class);
});
