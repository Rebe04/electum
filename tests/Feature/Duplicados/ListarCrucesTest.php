<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * C-001 con L-001 y L-002, C-002 con L-003, L-004 sin coordinador. La cédula 100 la tienen
 * activa L-001, L-002 y L-003 (y descartada L-004): es el único cruce.
 *
 * @return array<string, Usuario>
 */
function escenarioCruces(): array
{
    $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
    $c1 = Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Díaz']);
    $c2 = Usuario::factory()->coordinador()->create(['codigo' => 'C-002', 'nombre' => 'Ciro Vega']);
    $l1 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-001', 'nombre' => 'Ana Pérez']);
    $l2 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-002', 'nombre' => 'Beto Ruiz']);
    $l3 = Usuario::factory()->lider($c2)->create(['codigo' => 'L-003', 'nombre' => 'Lina Gil']);
    $l4 = Usuario::factory()->lider()->create(['codigo' => 'L-004', 'nombre' => 'Raúl Mora']);

    foreach ([$l1, $l2, $l3] as $i => $lider) {
        Referido::factory()->de($lider)->create(['cedula' => '100', 'nombre_completo' => 'María López', 'creado_en' => now()->subDays(3 - $i)]);
    }
    Referido::factory()->de($l4)->descartado()->create(['cedula' => '100']);

    // Sin cruce: la otra fila está descartada, o solo la tiene un líder.
    Referido::factory()->de($l1)->create(['cedula' => '200']);
    Referido::factory()->de($l2)->descartado()->create(['cedula' => '200']);
    Referido::factory()->de($l1)->create(['cedula' => '300']);

    return compact('admin', 'c1', 'c2', 'l1', 'l2', 'l3', 'l4');
}

/**
 * @param  array<string, mixed>  $consulta
 * @return TestResponse<Response>
 */
function verCruces(Usuario $como, array $consulta = []): TestResponse
{
    return ingresarComo($como)->get(route('duplicados.index', $consulta));
}

/**
 * Por cada cruce de la página: cédula => códigos de sus líderes, en orden (PHP vuelve entera
 * la clave de una cédula).
 *
 * @param  TestResponse<Response>  $respuesta
 * @return array<int|string, list<string>>
 */
function crucesListados(TestResponse $respuesta): array
{
    $cruces = [];
    $respuesta->assertOk()->assertInertia(function (Assert $p) use (&$cruces) {
        $p->component('Duplicados/Index');

        foreach ($p->toArray()['props']['grupos']['data'] as $grupo) {
            $cruces[$grupo['cedula']] = array_values(array_map(fn (array $r): string => $r['lider']['codigo'], $grupo['registros']));
        }
    });

    return $cruces;
}

describe('RF-DUP-01 Listar cruces', function () {
    it('agrupa por cédula a las personas activas con más de un líder', function () {
        $u = escenarioCruces();

        verCruces($u['admin'])->assertInertia(fn (Assert $p) => $p
            ->where('grupos.total', 1)
            ->where('grupos.data.0.cedula', '100')
            ->where('grupos.data.0.nombre', 'María López')
            ->where('grupos.data.0.puede_resolver', true)
            ->count('grupos.data.0.registros', 3));

        expect(crucesListados(verCruces($u['admin'])))->toBe(['100' => ['L-001', 'L-002', 'L-003']]);
    });

    it('trae los datos de cada registro, su líder y el coordinador del líder', function () {
        $u = escenarioCruces();
        $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id]);
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);
        $registro = Referido::query()->where('cedula', '100')->where('lider_id', $u['l1']->id)->firstOrFail();
        $registro->update([
            'telefono' => '3001234567', 'municipio_id' => sanMartin()->id, 'puesto_id' => $puesto->id,
            'mesa' => '4', 'barrio_id' => $barrio->id,
        ]);

        verCruces($u['admin'])->assertInertia(fn (Assert $p) => $p->where('grupos.data.0.registros.0', [
            'id' => $registro->id,
            'nombre_completo' => 'María López',
            'telefono' => '3001234567',
            'municipio' => 'San Martín (Meta)',
            'puesto' => 'Colegio Central',
            'mesa' => '4',
            'barrio' => 'Centro',
            'creado' => $registro->creado_en->toIso8601String(),
            'lider' => ['id' => $u['l1']->id, 'codigo' => 'L-001', 'nombre' => 'Ana Pérez', 'rol' => 'lider'],
            'coordinador' => ['codigo' => 'C-001', 'nombre' => 'Carla Díaz'],
            'en_alcance' => true,
        ]));
    });

    it('si el líder es un coordinador, el coordinador es él mismo; si no hay, ninguno', function () {
        $u = escenarioCruces();
        Referido::factory()->de($u['c2'])->create(['cedula' => '500', 'creado_en' => now()->subDay()]);
        Referido::factory()->de($u['l4'])->create(['cedula' => '500', 'creado_en' => now()->subHours(12)]);
        Referido::factory()->de($u['admin'])->create(['cedula' => '500', 'creado_en' => now()]);

        verCruces($u['admin'])->assertInertia(fn (Assert $p) => $p
            ->where('grupos.data.0.cedula', '500')
            ->where('grupos.data.0.registros.0.coordinador', ['codigo' => 'C-002', 'nombre' => 'Ciro Vega'])
            ->where('grupos.data.0.registros.1.coordinador', null)
            ->where('grupos.data.0.registros.2.coordinador', null)
            ->where('grupos.data.0.registros.2.lider.rol', 'admin'));
    });

    it('el coordinador ve el cruce con los líderes de otro coordinador, pero no lo puede resolver', function () {
        $u = escenarioCruces();

        foreach (['c1' => [true, true, false], 'c2' => [false, false, true]] as $coordinador => $alcance) {
            verCruces($u[$coordinador])->assertInertia(fn (Assert $p) => $p
                ->where('grupos.total', 1)
                ->where('grupos.data.0.puede_resolver', false)
                ->where('grupos.data.0.registros.2.lider.nombre', 'Lina Gil')
                ->where('grupos.data.0.registros.0.en_alcance', $alcance[0])
                ->where('grupos.data.0.registros.1.en_alcance', $alcance[1])
                ->where('grupos.data.0.registros.2.en_alcance', $alcance[2]));
        }
    });

    it('el coordinador resuelve los cruces de sus líderes y de sus propios registros', function () {
        $u = escenarioCruces();
        Referido::factory()->de($u['c1'])->create(['cedula' => '200']);

        verCruces($u['c1'])->assertInertia(fn (Assert $p) => $p
            ->where('grupos.total', 2)
            ->where('grupos.data.0.cedula', '200')
            ->where('grupos.data.0.puede_resolver', true));
    });

    it('el coordinador no ve los cruces sin ningún registro de su alcance', function () {
        $u = escenarioCruces();
        Referido::factory()->de($u['l3'])->create(['cedula' => '600']);
        Referido::factory()->de($u['l4'])->create(['cedula' => '600']);

        expect(array_keys(crucesListados(verCruces($u['c1']))))->toBe([100])
            ->and(array_keys(crucesListados(verCruces($u['c2']))))->toBe([600, 100]);
    });

    it('ordena por el registro más reciente de cada cruce; dentro, del más antiguo al más reciente', function () {
        $u = escenarioCruces();
        Referido::factory()->de($u['l3'])->create(['cedula' => '700', 'creado_en' => now()->subDays(10)]);
        Referido::factory()->de($u['l2'])->create(['cedula' => '700', 'creado_en' => now()->subDays(20)]);
        Referido::factory()->de($u['l4'])->create(['cedula' => '800', 'creado_en' => now()->subDays(30)]);
        Referido::factory()->de($u['l1'])->create(['cedula' => '800', 'creado_en' => now()->subHour()]);

        expect(crucesListados(verCruces($u['admin'])))->toBe([
            '800' => ['L-004', 'L-001'],
            '100' => ['L-001', 'L-002', 'L-003'],
            '700' => ['L-002', 'L-003'],
        ]);
    });

    it('muestra 50 cruces por página y cuenta todos', function () {
        $admin = Usuario::factory()->admin()->create();
        [$a, $b] = Usuario::factory()->count(2)->lider()->create()->all();

        foreach (range(1, 51) as $n) {
            Referido::factory()->de($a)->create(['cedula' => (string) (1000 + $n), 'creado_en' => now()->subMinutes($n)]);
            Referido::factory()->de($b)->create(['cedula' => (string) (1000 + $n), 'creado_en' => now()->subMinutes($n)]);
        }

        verCruces($admin)->assertInertia(fn (Assert $p) => $p->where('grupos.total', 51)->count('grupos.data', 50));
        expect(array_keys(crucesListados(verCruces($admin, ['pagina' => 2]))))->toBe([1051]);
    });

    it('una página que ya no existe lleva a la última', function () {
        $u = escenarioCruces();

        verCruces($u['admin'], ['pagina' => 4])->assertRedirect(route('duplicados.index'));

        Referido::query()->where('cedula', '100')->update(['estado' => 'descartado']);
        verCruces($u['admin'], ['pagina' => 2])->assertRedirect(route('duplicados.index'));
        verCruces($u['admin'])->assertInertia(fn (Assert $p) => $p->where('grupos.total', 0)->where('grupos.data', []));
    });

    it('el líder, el testigo y el encuestador no entran', function (string $rol) {
        verCruces(Usuario::factory()->{$rol}()->create())->assertForbidden();
    })->with(['líder' => ['lider'], 'testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('el soporte ve y resuelve como el administrador', function () {
        escenarioCruces();

        verCruces(Usuario::factory()->soporte()->create())->assertInertia(fn (Assert $p) => $p
            ->where('grupos.total', 1)
            ->where('grupos.data.0.puede_resolver', true));
    });
});
