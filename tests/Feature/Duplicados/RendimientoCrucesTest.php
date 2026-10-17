<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Usuario;

/**
 * Cierre de F7: con 100.000 referidos (4.000 cruces, 80 páginas) la página de cruces responde en menos de
 * 300 ms. Excluida de la corrida normal: `php artisan test --group=rendimiento`.
 */
describe('RF-DUP-01 Rendimiento de los cruces', function () {
    it('lista los cruces de 100.000 registros en menos de 300 ms', function () {
        $admin = Usuario::factory()->admin()->create();
        $coord = Usuario::factory()->coordinador()->create();
        $lideres = Usuario::factory()->count(200)->lider($coord)->create();
        $otros = Usuario::factory()->count(300)->lider()->create();

        cienMilReferidos($lideres->concat($otros), Puesto::factory()->create(['municipio_id' => sanMartin()->id]), Barrio::factory()->create());

        $medir = function (Usuario $quien, array $consulta): float {
            $caso = ingresarComo($quien);
            $caso->get(route('duplicados.index', $consulta))->assertOk(); // calienta caché y planes
            $inicio = hrtime(true);
            $caso->get(route('duplicados.index', $consulta))->assertOk();

            return (hrtime(true) - $inicio) / 1e6;
        };

        $tiempos = [
            'admin' => $medir($admin, []),
            'admin última página' => $medir($admin, ['pagina' => 80]),
            'coordinador' => $medir($coord, []),
        ];

        fwrite(STDERR, PHP_EOL.collect($tiempos)->map(fn (float $ms, string $caso) => sprintf('  %-22s %6.1f ms', $caso, $ms))->implode(PHP_EOL).PHP_EOL);

        expect(collect($tiempos)->filter(fn (float $ms) => $ms >= 300)->all())->toBe([]);
    })->group('rendimiento');
});
