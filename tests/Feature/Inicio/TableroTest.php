<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/** @return TestResponse<Response> */
function verTablero(Usuario $como): TestResponse
{
    return ingresarComo($como)->get(route('tablero'));
}

/**
 * Props de la página más las diferidas (`lideres`, `barrios`).
 *
 * @return array<string, mixed>
 */
function tableroDe(Usuario $como): array
{
    $props = [];
    verTablero($como)->assertOk()->assertInertia(function (Assert $p) use (&$props) {
        $p->component('Inicio/Index');
        $props = $p->toArray()['props'];
        $p->loadDeferredProps(function (Assert $diferidas) use (&$props) {
            $props = [...$props, ...$diferidas->toArray()['props']];
        });
    });

    return $props;
}

// El municipio predeterminado (RN-13) existe siempre: el mapa de Inicio lo usa.
beforeEach(fn () => sanMartin());

describe('RF-INF-06 Inicio (escenario I)', function () {
    it('el administrador ve la campaña completa, con las mismas cifras de los informes', function () {
        $e = escenarioInformes();
        $t = tableroDe($e['usuarios']['A-001']);

        expect($t)->toMatchArray(['supervisor' => true, 'admin' => true, 'hoy' => '2026-10-17', 'cruces' => 1])
            ->and($t['actualizado'])->toBe('2026-10-17T20:00:00+00:00')
            ->and($t['resumen'])->toMatchArray([
                'registros' => 6, 'personas' => 4, 'ultimos_7_dias' => 5,
                'equipo' => ['total' => 5, 'con_registros' => 4, 'activos_24h' => 1],
            ])
            ->and($t['resumen']['por_dia'])->toHaveCount(30)
            // El puesto de la factory tiene 10 mesas y no hay testigos.
            ->and($t['mesas'])->toBe(['con_testigo' => 0, 'definidas' => 10])
            ->and($t['barrios'])->toBe([
                'filas' => [['barrio' => 'La Esperanza', 'municipio' => 'San Martín (Meta)', 'personas' => 3], ['barrio' => 'Centro', 'municipio' => 'San Martín (Meta)', 'personas' => 2]],
                'total' => 2,
            ])
            ->and($t['lideres']['total'])->toBe(6)
            ->and($t['lideres']['filas'])->toBe([
                ['codigo' => 'L-001', 'nombre' => 'Ana Pérez', 'coordinador' => 'C-001 - Carla Gómez', 'registros' => 2, 'duplicados' => 1, 'ultimo_registro' => '2026-10-17 08:10:00', 'activo' => true],
                ['codigo' => 'L-003', 'nombre' => 'Ciro Díaz', 'coordinador' => 'C-002 - Darío Mora', 'registros' => 2, 'duplicados' => 1, 'ultimo_registro' => '2026-10-17 08:40:00', 'activo' => true],
                ['codigo' => 'C-001', 'nombre' => 'Carla Gómez', 'coordinador' => null, 'registros' => 1, 'duplicados' => 0, 'ultimo_registro' => '2026-10-07 15:00:00', 'activo' => true],
                ['codigo' => 'L-002', 'nombre' => 'Beto Ruiz', 'coordinador' => 'C-001 - Carla Gómez', 'registros' => 1, 'duplicados' => 1, 'ultimo_registro' => '2026-10-17 08:20:00', 'activo' => true],
                ['codigo' => 'C-002', 'nombre' => 'Darío Mora', 'coordinador' => null, 'registros' => 0, 'duplicados' => 0, 'ultimo_registro' => null, 'activo' => true],
            ]);
    });

    it('el coordinador ve su equipo: sus cruces, sus barrios y sus líderes, sin la columna de coordinador', function () {
        $e = escenarioInformes();
        $t = tableroDe($e['usuarios']['C-001']);

        expect($t)->toMatchArray(['supervisor' => true, 'admin' => false, 'cruces' => 1])
            ->and($t['resumen'])->toMatchArray(['registros' => 4, 'personas' => 3, 'equipo' => ['total' => 3, 'con_registros' => 3, 'activos_24h' => 1]])
            ->and($t['barrios']['filas'])->toBe([['barrio' => 'Centro', 'municipio' => 'San Martín (Meta)', 'personas' => 2], ['barrio' => 'La Esperanza', 'municipio' => 'San Martín (Meta)', 'personas' => 1]])
            ->and($t['lideres']['total'])->toBe(4)
            ->and(array_column($t['lideres']['filas'], 'codigo'))->toBe(['L-001', 'C-001', 'L-002', 'L-004'])
            ->and(array_column($t['lideres']['filas'], 'coordinador'))->toBe([null, null, null, null])
            ->and(array_column($t['lideres']['filas'], 'activo'))->toBe([true, true, true, false]);
    });

    it('el líder ve solo lo suyo: nada de cruces, cobertura, otros líderes ni exportación', function () {
        $e = escenarioInformes();
        $t = tableroDe($e['usuarios']['L-003']);

        expect($t)->toMatchArray(['supervisor' => false, 'admin' => false])
            ->and($t)->not->toHaveKeys(['cruces', 'mesas', 'lideres'])
            ->and($t['resumen'])->toMatchArray(['registros' => 2, 'personas' => 2, 'personas_duplicadas' => 1, 'equipo' => null])
            ->and($t['barrios'])->toBe(['filas' => [['barrio' => 'La Esperanza', 'municipio' => 'San Martín (Meta)', 'personas' => 2]], 'total' => 1]);
    });

    it('el líder no puede pedir la tabla de líderes con una recarga parcial', function () {
        $e = escenarioInformes();

        ingresarComo($e['usuarios']['L-003'])
            ->withHeaders([...cabecerasInertia(), 'X-Inertia-Partial-Component' => 'Inicio/Index', 'X-Inertia-Partial-Data' => 'lideres,cruces,mesas'])
            ->get(route('tablero'))
            ->assertOk()
            ->assertJsonMissingPath('props.lideres')
            ->assertJsonMissingPath('props.cruces')
            ->assertJsonMissingPath('props.mesas');
    });

    it('la tabla de líderes y los barrios llegan diferidos', function () {
        $e = escenarioInformes();

        verTablero($e['usuarios']['A-001'])->assertInertia(fn (Assert $p) => $p
            ->has('resumen')
            ->missing('lideres')
            ->missing('barrios'));
    });

    it('trae solo los 5 primeros líderes y los 6 primeros barrios, con el total de filas', function () {
        $admin = Usuario::factory()->admin()->create();
        $lideres = Usuario::factory()->count(7)->lider()->create();
        foreach ($lideres as $i => $lider) {
            Referido::factory()->de($lider)->count($i + 1)->create();
        }

        $t = tableroDe($admin);

        expect($t['lideres']['filas'])->toHaveCount(5)
            ->and($t['lideres']['total'])->toBe(7)
            ->and(array_column($t['lideres']['filas'], 'registros'))->toBe([7, 6, 5, 4, 3]);
    });

    it('trae los 6 barrios con más personas, en el orden del informe, y cuántos hay', function () {
        $admin = Usuario::factory()->admin()->create();
        $lider = Usuario::factory()->lider()->create();
        foreach (range(1, 8) as $personas) {
            $barrio = Barrio::factory()->create(['nombre' => "Barrio {$personas}"]);
            Referido::factory()->de($lider)->count($personas)->create(['barrio_id' => $barrio->id]);
        }

        $barrios = tableroDe($admin)['barrios'];

        expect($barrios['total'])->toBe(8)
            ->and(array_column($barrios['filas'], 'personas'))->toBe([8, 7, 6, 5, 4, 3])
            ->and($barrios['filas'][0]['barrio'])->toBe('Barrio 8');
    });
});

describe('RF-INF-06 Inicio: duplicados y mesas', function () {
    it('cuenta todas las personas con cruce, no solo la primera página de Duplicados', function () {
        $admin = Usuario::factory()->admin()->create();
        [$uno, $dos] = Usuario::factory()->count(2)->lider()->create()->all();
        foreach (range(1, 55) as $i) {
            Referido::factory()->de($uno)->create(['cedula' => (string) (1000 + $i)]);
            Referido::factory()->de($dos)->create(['cedula' => (string) (1000 + $i)]);
        }

        expect(tableroDe($admin)['cruces'])->toBe(55);
    });

    it('muestra la cobertura de toda la campaña, igual para el admin y el coordinador (escenario C)', function (string $quien) {
        $u = escenarioCobertura();

        expect(tableroDe($u[$quien])['mesas'])->toBe(['con_testigo' => 4, 'definidas' => 6]);
    })->with(['admin' => ['admin'], 'coordinador' => ['c1']]);
});

describe('RF-INF-06 Inicio: acceso', function () {
    it('comparte el límite de Informes: 60 peticiones por minuto entre las dos pantallas', function () {
        $lider = Usuario::factory()->lider()->create();
        $caso = ingresarComo($lider);

        foreach (range(1, 30) as $i) {
            $caso->get(route('tablero'))->assertOk();
            $caso->get(route('informes.index'))->assertOk();
        }

        $caso->get(route('tablero'))->assertTooManyRequests();
    });

    it('testigos y encuestadores no tienen Inicio', function (string $rol) {
        verTablero(Usuario::factory()->{$rol}()->create())->assertForbidden();
    })->with(['testigo', 'encuestador']);

    it('el soporte ve el tablero del administrador y nunca aparece entre los líderes', function () {
        escenarioInformes();
        $t = tableroDe(Usuario::factory()->soporte()->create());

        expect($t)->toMatchArray(['supervisor' => true, 'admin' => true])
            ->and($t['resumen']['registros'])->toBe(6)
            ->and(array_column($t['lideres']['filas'], 'codigo'))->not->toContain('SOPORTE');
    });
});
