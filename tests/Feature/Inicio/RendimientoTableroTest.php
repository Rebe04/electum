<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Usuario;

/**
 * RF-INF-06 · RNF-02: con 100.000 referidos, Inicio y cada carga diferida responden en menos de
 * 300 ms. Excluida de la corrida normal: `php artisan test --group=rendimiento`.
 */
describe('RF-INF-06 Rendimiento de Inicio', function () {
    it('la página y cada carga diferida responden en menos de 300 ms con 100.000 registros', function () {
        $admin = Usuario::factory()->admin()->create();
        $coord = Usuario::factory()->coordinador()->create();
        $lideres = Usuario::factory()->count(200)->lider($coord)->create();
        $otros = Usuario::factory()->count(300)->lider()->create();

        cienMilReferidos($lideres->concat($otros), Puesto::factory()->create(['municipio_id' => sanMartin()->id]), Barrio::factory()->create());

        $medir = function (Usuario $quien, ?string $diferida): float {
            $caso = ingresarComo($quien);
            $cabeceras = $diferida === null ? [] : [...cabecerasInertia(), 'X-Inertia-Partial-Component' => 'Inicio/Index', 'X-Inertia-Partial-Data' => $diferida];
            $caso->withHeaders($cabeceras)->get(route('tablero'))->assertOk(); // calienta caché y planes
            $inicio = hrtime(true);
            $caso->withHeaders($cabeceras)->get(route('tablero'))->assertOk();

            return (hrtime(true) - $inicio) / 1e6;
        };

        $tiempos = [];
        foreach (['admin' => $admin, 'coordinador' => $coord, 'líder' => $lideres->first()] as $rol => $quien) {
            $tiempos["{$rol} página"] = $medir($quien, null);
            $tiempos["{$rol} barrios"] = $medir($quien, 'barrios');
            if ($rol !== 'líder') {
                $tiempos["{$rol} líderes"] = $medir($quien, 'lideres');
            }
        }

        fwrite(STDERR, PHP_EOL.collect($tiempos)->map(fn (float $ms, string $caso) => sprintf('  %-22s %6.1f ms', $caso, $ms))->implode(PHP_EOL).PHP_EOL);

        expect(collect($tiempos)->filter(fn (float $ms) => $ms >= 300)->all())->toBe([]);
    })->group('rendimiento');
});
