<?php

declare(strict_types=1);

use App\Models\Puesto;
use App\Models\Testigo;
use App\Models\Usuario;

/**
 * Escenario C de doc 08 §7 (RF-TES-08).
 *
 * @return array<string, Usuario>
 */
function escenarioCobertura(): array
{
    $e = escenarioTestigos();
    $central = $e['puesto'];
    $norte = Puesto::factory()->create(['nombre' => 'Escuela Norte', 'municipio_id' => sanMartin()->id, 'mesas' => null]);
    $coliseo = Puesto::factory()->create(['nombre' => 'Coliseo', 'municipio_id' => sanMartin()->id, 'mesas' => 4, 'activo' => false]);

    foreach ([
        [$e['c1'], $central, [1, 2, 3], true],
        [$e['c2'], $central, [3, 4], true],
        [$e['c2'], $central, [5, 6], false],
        [$e['c2'], $central, null, true],
        [$e['c2'], $norte, [1, 2], true],
        [$e['c2'], $coliseo, [1], true],
    ] as [$registra, $puesto, $mesas, $activo]) {
        Testigo::factory()->registradoPor($registra)->create([
            'puesto_id' => $puesto->id, 'mesas' => $mesas, 'activo' => $activo, 'responsabilidad_id' => $e['responsabilidad']->id,
        ]);
    }

    return ['admin' => $e['admin'], 'c1' => $e['c1']];
}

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
