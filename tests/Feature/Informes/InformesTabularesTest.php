<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Tabla del informe (prop `tabla`).
 *
 * @param  array<string, mixed>  $filtros
 * @return array<string, mixed>
 */
function tablaDe(Usuario $como, string $tipo, array $filtros = []): array
{
    $tabla = [];
    verInforme($como, ['tipo' => $tipo, ...$filtros])->assertOk()->assertInertia(function (Assert $p) use ($tipo, &$tabla) {
        $p->component('Informes/Index')->where('tipo', $tipo)->where('resumen', null);
        $tabla = $p->toArray()['props']['tabla'];
    });

    return $tabla;
}

/**
 * Filas como listas de valores, en el orden de las columnas.
 *
 * @param  array<string, mixed>  $filtros
 * @return list<list<mixed>>
 */
function filasDe(Usuario $como, string $tipo, array $filtros = []): array
{
    $tabla = tablaDe($como, $tipo, $filtros);
    $claves = array_column($tabla['columnas'], 'clave');

    return array_values(array_map(fn (array $fila): array => array_map(fn (string $clave): mixed => $fila[$clave], $claves), $tabla['filas']));
}

describe('RF-INF-03 Informes tabulares (escenario I)', function () {
    it('por municipio: personas de mayor a menor, sin municipios en cero, con total sin personas', function () {
        $e = escenarioInformes();
        $admin = $e['usuarios']['A-001'];
        $tabla = tablaDe($admin, 'municipios');

        expect($tabla['titulo'])->toBe('Personas por municipio de votación')
            ->and(array_column($tabla['columnas'], 'titulo'))->toBe(['Departamento', 'Municipio', 'Personas', 'Registros', 'Sin mesa'])
            ->and(filasDe($admin, 'municipios'))->toBe([
                ['Meta', 'San Martín', 3, 4, 1],
                ['Meta', 'Granada', 2, 2, 1],
            ])
            ->and($tabla['totales'])->toBe(['personas' => null, 'registros' => 6, 'sin_mesa' => 2])
            ->and($tabla['barra'])->toBe('personas')
            ->and($tabla['total_filas'])->toBe(2)
            ->and(filasDe($admin, 'municipios', ['municipio' => $e['granada']->id]))->toBe([['Meta', 'Granada', 2, 2, 1]]);
    });

    it('por barrio cuenta personas únicas: Centro tiene 3 registros pero 2 personas', function () {
        $e = escenarioInformes();

        expect(filasDe($e['usuarios']['A-001'], 'barrios'))->toBe([
            ['La Esperanza', 'San Martín (Meta)', 3, 3, 1],
            ['Centro', 'San Martín (Meta)', 2, 3, 1],
        ]);
    });

    it('por barrio separa los municipios y agrupa los escritos a mano sin distinguir mayúsculas, con la escritura del más antiguo', function () {
        $e = escenarioInformes();
        $centroDeGranada = Barrio::factory()->de($e['granada'])->create(['nombre' => 'Centro']);
        $lider = $e['usuarios']['L-001'];
        $enGranada = ['municipio_id' => $e['granada']->id, 'puesto_id' => null, 'puesto_texto' => 'Escuela Rural'];
        Referido::factory()->de($lider)->create([...$enGranada, 'cedula' => '900', 'barrio_id' => $centroDeGranada->id, 'creado_en' => now()]);
        Referido::factory()->de($lider)->create([...$enGranada, 'cedula' => '901', 'barrio_id' => null, 'barrio_texto' => 'Vereda Alta', 'creado_en' => now()->subMinutes(5)]);
        Referido::factory()->de($lider)->create([...$enGranada, 'cedula' => '902', 'barrio_id' => null, 'barrio_texto' => 'vereda alta', 'creado_en' => now()]);

        expect(filasDe($e['usuarios']['A-001'], 'barrios'))->toBe([
            ['La Esperanza', 'San Martín (Meta)', 3, 3, 1],
            ['Centro', 'San Martín (Meta)', 2, 3, 1],
            ['Vereda Alta', 'Granada (Meta)', 2, 2, 0],
            ['Centro', 'Granada (Meta)', 1, 1, 0],
        ]);
    });

    it('por puesto agrupa el puesto escrito sin distinguir mayúsculas y muestra la escritura del más antiguo', function () {
        $e = escenarioInformes();

        expect(filasDe($e['usuarios']['A-001'], 'puestos'))->toBe([
            ['San Martín (Meta)', 'Colegio Central', 3, 4, 3, 1],
            ['Granada (Meta)', 'Escuela Rural', 2, 2, 1, 1],
        ]);
    });

    it('un puesto de la lista y uno escrito con el mismo nombre en el mismo municipio son una fila', function () {
        $e = escenarioInformes();
        Referido::factory()->de($e['usuarios']['L-002'])->create([
            'municipio_id' => $e['sanMartin']->id, 'puesto_id' => null, 'puesto_texto' => 'colegio central', 'mesa' => '5',
            'barrio_id' => $e['centro']->id, 'creado_en' => now(),
        ]);

        expect(filasDe($e['usuarios']['A-001'], 'puestos')[0])->toBe(['San Martín (Meta)', 'Colegio Central', 4, 5, 4, 1]);
    });

    it('por mesa: municipio, puesto y mesa en orden numérico, "Sin mesa" al final', function () {
        $e = escenarioInformes();

        expect(filasDe($e['usuarios']['A-001'], 'mesas'))->toBe([
            ['Granada (Meta)', 'Escuela Rural', '2', 1],
            ['Granada (Meta)', 'Escuela Rural', 'Sin mesa', 1],
            ['San Martín (Meta)', 'Colegio Central', '1', 1],
            ['San Martín (Meta)', 'Colegio Central', '2', 1],
            ['San Martín (Meta)', 'Colegio Central', '10', 1],
            ['San Martín (Meta)', 'Colegio Central', 'Sin mesa', 1],
        ]);
    });

    it('por mesa: primero las que empiezan por dígitos (por su número), luego las demás en orden alfabético', function () {
        $admin = Usuario::factory()->admin()->create();
        $puesto = Puesto::factory()->create(['nombre' => 'Coliseo', 'municipio_id' => sanMartin()->id]);
        $barrio = Barrio::factory()->create();

        foreach (['B', '12A', '2', 'A1B2', '12', null, '010'] as $mesa) {
            Referido::factory()->de($admin)->create(['municipio_id' => sanMartin()->id, 'puesto_id' => $puesto->id, 'mesa' => $mesa, 'barrio_id' => $barrio->id]);
        }

        expect(array_column(filasDe($admin, 'mesas'), 2))->toBe(['2', '010', '12', '12A', 'A1B2', 'B', 'Sin mesa']);
    });

    it('por líder (admin): líderes y coordinadores, también inactivos y en cero; sin admins sin registros', function () {
        $e = escenarioInformes();
        $admin = $e['usuarios']['A-001'];
        $tabla = tablaDe($admin, 'lideres');

        expect(filasDe($admin, 'lideres'))->toBe([
            ['L-001', 'Ana Pérez', 'Líder', 'C-001 - Carla Gómez', 2, 1, 1, '2026-10-17 08:10:00', '2026-10-17 13:00:00', 'Activo'],
            ['L-003', 'Ciro Díaz', 'Líder', 'C-002 - Darío Mora', 2, 1, 1, '2026-10-17 08:40:00', '2026-10-16 09:00:00', 'Activo'],
            ['C-001', 'Carla Gómez', 'Coordinador', null, 1, 0, 0, '2026-10-07 15:00:00', null, 'Activo'],
            ['L-002', 'Beto Ruiz', 'Líder', 'C-001 - Carla Gómez', 1, 1, 0, '2026-10-17 08:20:00', null, 'Activo'],
            ['C-002', 'Darío Mora', 'Coordinador', null, 0, 0, 0, null, null, 'Activo'],
            ['L-004', 'Eva Sáenz', 'Líder', 'C-001 - Carla Gómez', 0, 0, 0, null, null, 'Inactivo'],
        ])->and($tabla['totales'])->toBe(['registros' => 6, 'duplicados' => 3, 'sin_mesa' => 2])
            ->and($tabla['barra'])->toBe('registros');
    });

    it('por líder con filtro de municipio: las filas en cero siguen apareciendo', function () {
        $e = escenarioInformes();

        expect(array_map(fn (array $f) => [$f[0], $f[4], $f[5], $f[6]], filasDe($e['usuarios']['A-001'], 'lideres', ['municipio' => $e['granada']->id])))->toBe([
            ['L-003', 2, 1, 1], ['C-001', 0, 0, 0], ['C-002', 0, 0, 0], ['L-001', 0, 0, 0], ['L-002', 0, 0, 0], ['L-004', 0, 0, 0],
        ]);
    });

    it('por líder visto por un coordinador: sus líderes (también la inactiva) y él mismo', function () {
        $e = escenarioInformes();

        expect(array_map(fn (array $f) => [$f[0], $f[4]], filasDe($e['usuarios']['C-001'], 'lideres')))->toBe([
            ['L-001', 2], ['C-001', 1], ['L-002', 1], ['L-004', 0],
        ]);
    });

    it('por líder: el filtro de líder deja su fila y el de coordinador las de su equipo', function () {
        $e = escenarioInformes();
        $admin = $e['usuarios']['A-001'];

        expect(array_column(filasDe($admin, 'lideres', ['lider' => $e['usuarios']['L-003']->id]), 0))->toBe(['L-003'])
            ->and(array_column(filasDe($admin, 'lideres', ['coordinador' => $e['usuarios']['C-001']->id]), 0))->toBe(['L-001', 'C-001', 'L-002', 'L-004']);
    });

    it('un coordinador que filtra por un líder de otro coordinador no ve nada de él', function () {
        $e = escenarioInformes();
        $c1 = $e['usuarios']['C-001'];
        $ajeno = ['lider' => $e['usuarios']['L-003']->id];

        expect(filasDe($c1, 'lideres', $ajeno))->toBe([])
            ->and(filasDe($c1, 'municipios', $ajeno))->toBe([])
            ->and(filasDe($c1, 'duplicados', $ajeno))->toBe([])
            ->and(filasDe($c1, 'sin_mesa', $ajeno))->toBe([]);
    });

    it('por líder: un administrador con registros aparece; el soporte nunca', function () {
        $e = escenarioInformes();
        Referido::factory()->de($e['usuarios']['A-001'])->create(['mesa' => '1']);
        Usuario::factory()->soporte()->create();

        $filas = filasDe($e['usuarios']['A-001'], 'lideres');

        $porCodigo = array_column($filas, 2, 0);

        expect($porCodigo['A-001'] ?? null)->toBe('Administrador')
            ->and(array_key_exists('SOPORTE', $porCodigo))->toBeFalse();
    });

    it('por coordinador: cada coordinador, con sus líderes activos y lo de su equipo', function () {
        $e = escenarioInformes();
        $admin = $e['usuarios']['A-001'];
        $tabla = tablaDe($admin, 'coordinadores');

        expect(filasDe($admin, 'coordinadores'))->toBe([
            ['C-001', 'Carla Gómez', 2, 4, 3, 2, 1],
            ['C-002', 'Darío Mora', 1, 2, 2, 1, 1],
        ])->and($tabla['totales'])->toBe(['lideres' => 3, 'registros' => 6, 'personas' => null, 'duplicados' => 3, 'sin_mesa' => 2])
            ->and($tabla['barra'])->toBe('personas');
    });

    it('por coordinador con filtros de coordinador y de líder', function () {
        $e = escenarioInformes();
        $admin = $e['usuarios']['A-001'];
        $sinCoordinador = Usuario::factory()->lider()->create();
        Referido::factory()->de($sinCoordinador)->create();

        expect(filasDe($admin, 'coordinadores', ['coordinador' => $e['usuarios']['C-002']->id]))->toBe([['C-002', 'Darío Mora', 1, 2, 2, 1, 1]])
            ->and(filasDe($admin, 'coordinadores', ['lider' => $e['usuarios']['L-001']->id]))->toBe([['C-001', 'Carla Gómez', 2, 2, 2, 1, 1]])
            ->and(filasDe($admin, 'coordinadores', ['lider' => $e['usuarios']['C-001']->id]))->toBe([['C-001', 'Carla Gómez', 2, 1, 1, 0, 0]])
            ->and(filasDe($admin, 'coordinadores', ['lider' => $sinCoordinador->id]))->toBe([]);
    });

    it('duplicados: con quién, aunque esté fuera del alcance de quien mira', function () {
        $e = escenarioInformes();
        $fila = ['100', 'María López', 3, 'L-001 Ana Pérez (coord. C-001) | L-002 Beto Ruiz (coord. C-001) | L-003 Ciro Díaz (coord. C-002)'];

        expect(filasDe($e['usuarios']['A-001'], 'duplicados'))->toBe([$fila])
            ->and(filasDe($e['usuarios']['C-002'], 'duplicados'))->toBe([$fila])
            ->and(tablaDe($e['usuarios']['A-001'], 'duplicados')['barra'])->toBeNull()
            ->and(tablaDe($e['usuarios']['A-001'], 'duplicados')['totales'])->toBeNull();
    });

    it('duplicados: veces de mayor a menor y, a igual, la cédula por su valor numérico', function () {
        $admin = Usuario::factory()->admin()->create();
        $lideres = Usuario::factory()->count(3)->lider()->create();

        foreach (['900' => 2, '1000' => 2, '50' => 3] as $cedula => $veces) {
            foreach ($lideres->take($veces) as $lider) {
                Referido::factory()->de($lider)->create(['cedula' => (string) $cedula]);
            }
        }

        expect(array_column(filasDe($admin, 'duplicados'), 0))->toBe(['50', '900', '1000']);
    });

    it('sin mesa: una fila por registro, con el puesto como se escribió, por puesto y nombre', function () {
        $e = escenarioInformes();
        [$r2, $r5] = [$e['r'][2], $e['r'][5]];

        expect(filasDe($e['usuarios']['A-001'], 'sin_mesa'))->toBe([
            ['José Ríos', '200', $r2->telefono, 'San Martín (Meta)', 'Colegio Central', 'Centro', 'L-001 - Ana Pérez'],
            ['Luis Gil', '300', $r5->telefono, 'Granada (Meta)', 'escuela rural', 'La Esperanza', 'L-003 - Ciro Díaz'],
        ]);
    });

    it('el líder ve solo lo suyo en los informes que tiene', function () {
        $e = escenarioInformes();
        $lider = $e['usuarios']['L-003'];

        expect(filasDe($lider, 'municipios'))->toBe([['Meta', 'Granada', 2, 2, 1]])
            ->and(array_column(filasDe($lider, 'sin_mesa'), 0))->toBe(['Luis Gil']);
    });

    it('sin datos la tabla llega vacía', function () {
        $admin = Usuario::factory()->admin()->create();

        expect(tablaDe($admin, 'barrios'))->toMatchArray(['filas' => [], 'total_filas' => 0]);
    });

    it('en pantalla llegan a lo más 500 filas, con el total de filas', function () {
        $admin = Usuario::factory()->admin()->create();
        $puesto = Puesto::factory()->create(['municipio_id' => sanMartin()->id]);
        $barrio = Barrio::factory()->create();
        Referido::factory()->count(501)->de($admin)->sinMesa()->create(['municipio_id' => sanMartin()->id, 'puesto_id' => $puesto->id, 'barrio_id' => $barrio->id]);

        $tabla = tablaDe($admin, 'sin_mesa');

        expect($tabla['filas'])->toHaveCount(500)->and($tabla['total_filas'])->toBe(501);
    });
});
