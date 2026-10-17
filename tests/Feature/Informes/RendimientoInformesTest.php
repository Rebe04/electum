<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Usuario;

/**
 * Cierre de F8: con 100.000 referidos cada pestaña de Informes responde en menos de 300 ms.
 * Excluida de la corrida normal: `php artisan test --group=rendimiento`.
 */
describe('RF-INF-02…03 Rendimiento de los informes', function () {
    it('cada pestaña con 100.000 registros responde en menos de 300 ms', function () {
        $admin = Usuario::factory()->admin()->create();
        $coord = Usuario::factory()->coordinador()->create();
        $lideres = Usuario::factory()->count(200)->lider($coord)->create();
        $otros = Usuario::factory()->count(300)->lider()->create();

        cienMilReferidos($lideres->concat($otros), Puesto::factory()->create(['municipio_id' => sanMartin()->id]), Barrio::factory()->create());

        $medir = function (Usuario $quien, string $tipo): float {
            $caso = ingresarComo($quien);
            $caso->get(route('informes.index', ['tipo' => $tipo]))->assertOk(); // calienta caché y planes
            $inicio = hrtime(true);
            $caso->get(route('informes.index', ['tipo' => $tipo]))->assertOk();

            return (hrtime(true) - $inicio) / 1e6;
        };

        $tiempos = [];
        foreach (['resumen', 'municipios', 'barrios', 'puestos', 'mesas', 'lideres', 'coordinadores', 'duplicados', 'sin_mesa'] as $tipo) {
            $tiempos["admin {$tipo}"] = $medir($admin, $tipo);
        }
        foreach (['resumen', 'lideres', 'duplicados', 'sin_mesa'] as $tipo) {
            $tiempos["coordinador {$tipo}"] = $medir($coord, $tipo);
        }

        fwrite(STDERR, PHP_EOL.collect($tiempos)->map(fn (float $ms, string $caso) => sprintf('  %-26s %6.1f ms', $caso, $ms))->implode(PHP_EOL).PHP_EOL);

        expect(collect($tiempos)->filter(fn (float $ms) => $ms >= 300)->all())->toBe([]);
    })->group('rendimiento');

    it('exporta todo (100.000 registros en la Base) en streaming, con poca memoria', function () {
        $admin = Usuario::factory()->admin()->create();
        $lideres = Usuario::factory()->count(500)->lider()->create();
        cienMilReferidos($lideres, Puesto::factory()->create(['municipio_id' => sanMartin()->id]), Barrio::factory()->create());

        $memoria = memory_get_usage(true);
        $inicio = hrtime(true);
        $libro = ingresarComo($admin)->get(route('exportar', ['tipo' => 'completo']))->assertOk()->streamedContent();
        $segundos = (hrtime(true) - $inicio) / 1e9;
        $megas = (memory_get_peak_usage(true) - $memoria) / 1048576;

        fwrite(STDERR, sprintf(PHP_EOL.'  exportación completa: %.1f s, %.1f MB de memoria, archivo de %.1f MB'.PHP_EOL, $segundos, $megas, strlen($libro) / 1048576));

        expect($segundos)->toBeLessThan(30)->and($megas)->toBeLessThan(128);
    })->group('rendimiento');
});
