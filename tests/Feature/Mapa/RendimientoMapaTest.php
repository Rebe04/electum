<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Usuario;

/**
 * RNF-02: con 100.000 referidos el mapa responde en menos de 300 ms.
 * Excluida de la corrida normal: `php artisan test --group=rendimiento`.
 */
describe('RF-MAP-02 Rendimiento del mapa', function () {
    it('con 100.000 registros responde en menos de 300 ms', function () {
        $admin = Usuario::factory()->admin()->create();
        $coord = Usuario::factory()->coordinador()->create();
        $lideres = Usuario::factory()->count(200)->lider($coord)->create();
        $otros = Usuario::factory()->count(300)->lider()->create();

        cienMilReferidos($lideres->concat($otros), Puesto::factory()->create(['municipio_id' => sanMartin()->id]), Barrio::factory()->create(['nombre' => 'El Prado']));

        $medir = function (Usuario $quien): float {
            $caso = ingresarComo($quien);
            $caso->get(route('mapa.index'))->assertOk(); // calienta caché y planes
            $inicio = hrtime(true);
            $caso->get(route('mapa.index'))->assertOk();

            return (hrtime(true) - $inicio) / 1e6;
        };

        $tiempos = ['admin' => $medir($admin), 'coordinador' => $medir($coord)];

        fwrite(STDERR, PHP_EOL.collect($tiempos)->map(fn (float $ms, string $caso) => sprintf('  mapa %-12s %6.1f ms', $caso, $ms))->implode(PHP_EOL).PHP_EOL);

        expect(collect($tiempos)->filter(fn (float $ms) => $ms >= 300)->all())->toBe([]);
    })->group('rendimiento');
});
