<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Usuario;

/**
 * DoD de F6: con 100.000 referidos el listado responde en menos de 300 ms. Excluida de la
 * corrida normal (depende de la máquina); se corre en el cierre de la fase:
 * `php artisan test --group=rendimiento`.
 */
describe('RF-REF-05 Rendimiento del listado', function () {
    it('lista 100.000 registros en menos de 300 ms', function () {
        $admin = Usuario::factory()->admin()->create();
        $coord = Usuario::factory()->coordinador()->create();
        $lideres = Usuario::factory()->count(200)->lider($coord)->create();
        $otros = Usuario::factory()->count(300)->lider()->create();
        $todos = $lideres->concat($otros);
        $puesto = Puesto::factory()->create(['municipio_id' => sanMartin()->id]);
        $barrio = Barrio::factory()->create();

        cienMilReferidos($todos, $puesto, $barrio);

        $medir = function (Usuario $quien, array $filtros): float {
            $caso = ingresarComo($quien);
            $caso->get(route('referidos.index', $filtros))->assertOk(); // calienta caché y planes
            $inicio = hrtime(true);
            $caso->get(route('referidos.index', $filtros))->assertOk();

            return (hrtime(true) - $inicio) / 1e6;
        };

        $tiempos = [
            'admin' => $medir($admin, ['pagina' => 1]),
            'admin página 500' => $medir($admin, ['pagina' => 500]),
            'admin busca un nombre' => $medir($admin, ['q' => 'maría pérez']),
            'admin busca un apellido' => $medir($admin, ['q' => 'londoño']),
            'admin busca una cédula' => $medir($admin, ['q' => '1054321']),
            'admin busca un teléfono' => $medir($admin, ['q' => '3000123']),
            'admin duplicados' => $medir($admin, ['duplicados' => 1]),
            'admin sin mesa' => $medir($admin, ['sin_mesa' => 1]),
            'admin teléfono repetido' => $medir($admin, ['telefono_repetido' => 1]),
            'admin por coordinador' => $medir($admin, ['coordinador' => $coord->id]),
            'coordinador' => $medir($coord, ['estado' => 'todos']),
            'líder' => $medir($lideres->firstOrFail(), ['pagina' => 1]),
        ];

        fwrite(STDERR, PHP_EOL.collect($tiempos)->map(fn (float $ms, string $caso) => sprintf('  %-22s %6.1f ms', $caso, $ms))->implode(PHP_EOL).PHP_EOL);

        expect(collect($tiempos)->filter(fn (float $ms) => $ms >= 300)->all())->toBe([]);
    })->group('rendimiento');
});
