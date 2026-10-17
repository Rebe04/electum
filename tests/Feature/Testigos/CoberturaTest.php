<?php

declare(strict_types=1);

use App\Models\Usuario;

describe('RF-TES-08 Cobertura de mesas (escenario C)', function () {
    it('indica mesas cubiertas, faltantes y repetidas, igual para el admin y el coordinador', function (string $quien) {
        $u = escenarioCobertura();

        $cobertura = ingresarComo($u[$quien])->get(route('testigos.index', ['vista' => 'cobertura']))->assertOk()
            ->viewData('page')['props']['cobertura'];

        expect($cobertura['puestos'])->toBe([
            ['municipio' => 'San Martín (Meta)', 'puesto' => 'Colegio Central', 'mesas' => 6, 'testigos' => 3, 'cubiertas' => 4, 'sin_testigo' => 2, 'cobertura' => 67, 'lista_sin_testigo' => '5, 6', 'repetidas' => '3'],
            ['municipio' => 'San Martín (Meta)', 'puesto' => 'Escuela Norte', 'mesas' => null, 'testigos' => 1, 'cubiertas' => 2, 'sin_testigo' => null, 'cobertura' => null, 'lista_sin_testigo' => null, 'repetidas' => '—'],
        ])->and($cobertura['totales'])->toBe(['testigos' => 4, 'mesas_definidas' => 6, 'mesas_con_testigo' => 4, 'cobertura' => 67]);
    })->with(['admin' => ['admin'], 'coordinador' => ['c1']]);

    it('sin puestos activos la cobertura llega vacía y sin porcentaje', function () {
        sanMartin();
        $admin = Usuario::factory()->admin()->create();

        $cobertura = ingresarComo($admin)->get(route('testigos.index', ['vista' => 'cobertura']))->viewData('page')['props']['cobertura'];

        expect($cobertura)->toBe(['puestos' => [], 'totales' => ['testigos' => 0, 'mesas_definidas' => 0, 'mesas_con_testigo' => 0, 'cobertura' => null]]);
    });
});
