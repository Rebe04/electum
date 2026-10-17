<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * DoD de F6: con 100.000 referidos el listado responde en menos de 300 ms. Excluida de la
 * corrida normal (depende de la máquina); se corre en el cierre de la fase:
 * `php artisan test --group=rendimiento`.
 */
describe('RF-REF-05 Rendimiento del listado', function () {
    it('lista 100.000 registros en menos de 300 ms', function () {
        $admin = Usuario::factory()->admin()->create();
        $coord = Usuario::factory()->coordinador()->create();
        $lideres = Usuario::factory()->count(200)->lider($coord)->create()->pluck('id')->all();
        $otros = Usuario::factory()->count(300)->lider()->create()->pluck('id')->all();
        $todos = [...$lideres, ...$otros];
        $puesto = Puesto::factory()->create(['municipio_id' => sanMartin()->id]);
        $barrio = Barrio::factory()->create();

        // Cada líder recibe 200 registros; 1 de cada 20 cédulas se repite con otro líder.
        DB::statement(<<<'SQL'
            insert into referidos (nombre_completo, cedula, telefono, municipio_id, puesto_id, mesa, barrio_id, lider_id, registrado_por, autorizacion_datos, estado)
            select (array['Ana','Beto','Carla','Diego','Elena','Fabio','Gloria','Hugo','Inés','Jorge','Karen','Luis','María','Nelson','Olga','Pedro','Rosa','Sergio','Tania','Víctor'])[g % 20 + 1]
                   || ' ' || (array['López','Ruiz','Díaz','Gómez','Pérez','Rojas','Vega','Gil','Castro','Muñoz','Ortiz','Silva','Reyes','Mora','Vargas','Herrera','Medina','Cruz','Ríos','Sáenz','Peña','Rincón','Parra','Suárez','Mejía','Acosta','Duarte','Niño','Ibáñez','Zapata'])[g / 20 % 30 + 1]
                   || ' ' || (array['Arango','Bernal','Cuervo','Delgado','Escobar','Franco','Guerrero','Hoyos','Jaramillo','Londoño','Montoya','Naranjo','Osorio','Patiño','Quintero','Restrepo','Salazar','Toro','Uribe','Valencia','Zuluaga','Álvarez','Ospina','Cárdenas','Bedoya'])[g / 600 % 25 + 1], (1000000 + case when g % 20 = 0 then g - 1 else g end)::text, '300' || lpad(g::text, 7, '0'),
                   ?, ?, case when g % 7 = 0 then null else (g % 30 + 1)::text end, ?,
                   (?::bigint[])[g % ? + 1], (?::bigint[])[g % ? + 1], true, case when g % 50 = 0 then 'descartado' else 'activo' end
            from generate_series(1, 100000) as g
            SQL, [sanMartin()->id, $puesto->id, $barrio->id, '{'.implode(',', $todos).'}', count($todos), '{'.implode(',', $todos).'}', count($todos)]);
        DB::statement('analyze referidos');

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
            'admin por coordinador' => $medir($admin, ['coordinador' => $coord->id]),
            'coordinador' => $medir($coord, ['estado' => 'todos']),
            'líder' => $medir(Usuario::query()->whereKey($lideres[0])->firstOrFail(), ['pagina' => 1]),
        ];

        fwrite(STDERR, PHP_EOL.collect($tiempos)->map(fn (float $ms, string $caso) => sprintf('  %-22s %6.1f ms', $caso, $ms))->implode(PHP_EOL).PHP_EOL);

        expect(collect($tiempos)->filter(fn (float $ms) => $ms >= 300)->all())->toBe([]);
    })->group('rendimiento');
});
