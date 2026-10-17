<?php

declare(strict_types=1);

use App\Models\Candidato;
use App\Models\Puesto;
use App\Models\ReporteMesa;
use App\Models\Testigo;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Props de la página del tablero.
 *
 * @param  array<string, mixed>  $consulta
 * @return array<string, mixed>
 */
function paginaDiaE(Usuario $quien, array $consulta = []): array
{
    return ingresarComo($quien)->get(route('diae.index', $consulta))->assertOk()->viewData('page')['props'];
}

/** @return array<string, mixed> */
function tableroDiaE(Usuario $quien): array
{
    return paginaDiaE($quien)['tablero'];
}

/**
 * Lo que se compara del consolidado: nombre, votos y porcentaje.
 *
 * @param  array<string, mixed>  $tablero
 * @return list<list<mixed>>
 */
function consolidadoDe(array $tablero): array
{
    return array_values(array_map(fn (array $c): array => [$c['nombre'], $c['votos'], $c['porcentaje']], $tablero['consolidado']));
}

/**
 * Ids de la lista de reportes, en orden.
 *
 * @param  array<string, mixed>  $tablero
 * @return list<int>
 */
function idsDe(array $tablero): array
{
    return array_column($tablero['reportes'], 'id');
}

/**
 * ¿Es principal cada reporte? Por id.
 *
 * @param  array<string, mixed>  $tablero
 * @return array<int, bool>
 */
function principalesDe(array $tablero): array
{
    return array_column($tablero['reportes'], 'principal', 'id');
}

describe('RF-DIA-07 Tablero Día E (escenario E)', function () {
    it('administrador: 3 de 4 mesas, el consolidado de los principales, alertas y avance', function () {
        $e = escenarioDiaE();

        $t = tableroDiaE($e['admin']);

        expect($t)->toMatchArray([
            'mesas_total' => 4, 'mesas_reportadas' => 3, 'porcentaje_mesas' => 75,
            'votos_urna' => 215, 'blanco' => 10, 'nulos' => 4, 'no_marcados' => 4,
            'candidatos' => 2, 'alertas' => 2, 'total_reportes' => 4,
        ])
            ->and(consolidadoDe($t))->toBe([['Lista A', 122, 58.9], ['Lista B', 75, 36.2]])
            ->and(idsDe($t))->toBe([$e['R4']->id, $e['R2']->id, $e['R3']->id, $e['R1']->id])
            ->and(array_column($t['reportes'], 'principal'))->toBe([true, true, true, false])
            ->and($t['avance'])->toBe([
                ['puesto_id' => $e['central']->id, 'municipio' => 'San Martín (Meta)', 'puesto' => 'Colegio Central', 'mesas' => 4, 'reportadas' => 3, 'pendientes' => [4]],
                ['puesto_id' => $e['norte']->id, 'municipio' => 'San Martín (Meta)', 'puesto' => 'Escuela Norte', 'mesas' => null, 'reportadas' => 0, 'pendientes' => null],
            ]);

        $distinto = 'Otro testigo reportó cifras distintas para esta misma mesa.';
        $alertas = array_column($t['reportes'], 'alertas', 'id');
        expect($alertas[$e['R1']->id])->toBe([$distinto])
            ->and($alertas[$e['R2']->id])->toBe([$distinto])
            ->and($alertas[$e['R3']->id])->toBe([])
            ->and($alertas[$e['R4']->id])->toBe([]);
    });

    it('cada reporte trae puesto, mesa, cifras, hora, testigo, teléfono, votos y total de candidatos', function () {
        $e = escenarioDiaE();
        $e['R4']->update(['sufragantes' => 70, 'observaciones' => 'Reclamación en la mesa']);

        $r4 = tableroDiaE($e['admin'])['reportes'][0];

        expect($r4)->toBe([
            'id' => $e['R4']->id, 'puesto_id' => $e['central']->id, 'puesto' => 'Colegio Central', 'municipio' => 'San Martín (Meta)', 'mesa' => 3,
            'sufragantes' => 70, 'votos_urna' => 60, 'blanco' => 2, 'nulos' => 2, 'no_marcados' => 1,
            'observaciones' => 'Reclamación en la mesa', 'hora' => '2026-10-25T10:00:00-05:00',
            'testigo' => 'Testigo Tres', 'telefono' => '3000000003',
            'votos' => [['candidato_id' => $e['a']->id, 'votos' => 30], ['candidato_id' => $e['b']->id, 'votos' => 25]],
            'total_candidatos' => 55, 'alertas' => [], 'principal' => true,
        ]);
    });

    it('coordinador C-001: solo los reportes de sus testigos, 2 de 4 mesas y su avance', function () {
        $e = escenarioDiaE();

        $t = tableroDiaE($e['c1']);

        expect($t)->toMatchArray([
            'mesas_total' => 4, 'mesas_reportadas' => 2, 'porcentaje_mesas' => 50,
            'votos_urna' => 155, 'blanco' => 8, 'nulos' => 2, 'no_marcados' => 3, 'alertas' => 2, 'total_reportes' => 3,
        ])
            ->and(consolidadoDe($t))->toBe([['Lista A', 92, 61.3], ['Lista B', 50, 33.3]])
            ->and(idsDe($t))->toBe([$e['R2']->id, $e['R3']->id, $e['R1']->id])
            ->and($t['avance'])->toHaveCount(1)
            ->and($t['avance'][0])->toMatchArray(['puesto' => 'Colegio Central', 'reportadas' => 2, 'pendientes' => [3, 4]]);
    });

    it('coordinador C-002: 1 de 4 mesas y sin alertas (no ve el reporte del otro testigo)', function () {
        $e = escenarioDiaE();

        $t = tableroDiaE($e['c2']);

        expect($t)->toMatchArray([
            'mesas_reportadas' => 1, 'porcentaje_mesas' => 25, 'votos_urna' => 60,
            'blanco' => 2, 'nulos' => 2, 'no_marcados' => 1, 'alertas' => 0,
        ])
            ->and(consolidadoDe($t))->toBe([['Lista A', 30, 52.6], ['Lista B', 25, 43.9]])
            ->and(idsDe($t))->toBe([$e['R4']->id])
            ->and($t['avance'][0])->toMatchArray(['reportadas' => 1, 'pendientes' => [1, 2, 4]]);
    });

    it('con la misma hora exacta en dos reportes de una mesa, es principal el de id mayor', function () {
        $e = escenarioDiaE(['R1' => '09:00']);

        $t = tableroDiaE($e['admin']);

        expect(principalesDe($t)[$e['R2']->id])->toBeTrue()
            ->and(principalesDe($t)[$e['R1']->id])->toBeFalse()
            ->and(consolidadoDe($t))->toBe([['Lista A', 122, 58.9], ['Lista B', 75, 36.2]]);
    });

    it('compara la hora con milisegundos: un milisegundo después gana aunque tenga id menor', function () {
        $e = escenarioDiaE(['R1' => '09:00:00.001']);

        $principales = principalesDe(tableroDiaE($e['admin']));

        expect($principales[$e['R1']->id])->toBeTrue()
            ->and($principales[$e['R2']->id])->toBeFalse();
    });

    it('la hora de un reporte corregido es la de la corrección', function () {
        $e = escenarioDiaE();
        $e['R1']->update(['actualizado_en' => CarbonImmutable::parse('2026-10-25 11:00', 'America/Bogota')->utc()]);

        $t = tableroDiaE($e['admin']);

        expect(idsDe($t)[0])->toBe($e['R1']->id)
            ->and($t['reportes'][0]['principal'])->toBeTrue()
            ->and($t['reportes'][0]['hora'])->toBe('2026-10-25T11:00:00-05:00');
    });

    it('un candidato inactivo con votos sigue en el consolidado; uno sin votos no aparece', function () {
        $e = escenarioDiaE();
        $e['b']->update(['activo' => false]);
        Candidato::factory()->create(['nombre' => 'Lista C', 'orden' => 3, 'activo' => false]);

        $t = tableroDiaE($e['admin']);

        expect(consolidadoDe($t))->toBe([['Lista A', 122, 58.9], ['Lista B', 75, 36.2]])
            ->and($t['candidatos'])->toBe(1);
    });

    it('lista los candidatos activos aunque sumen 0 y empata por el orden del tarjetón', function () {
        $e = escenarioDiaE();
        Candidato::factory()->create(['nombre' => 'Lista Y', 'orden' => 9]);
        Candidato::factory()->create(['nombre' => 'Lista Z', 'orden' => 0]);

        expect(array_column(tableroDiaE($e['admin'])['consolidado'], 'nombre'))->toBe(['Lista A', 'Lista B', 'Lista Z', 'Lista Y']);
    });

    it('el avance del coordinador incluye los puestos de sus testigos retirados', function () {
        $e = escenarioDiaE();
        $sur = Puesto::factory()->create(['nombre' => 'Instituto Sur', 'municipio_id' => sanMartin()->id, 'mesas' => 2]);
        Testigo::factory()->registradoPor($e['c2'])->retirado()->create(['puesto_id' => $sur->id]);

        expect(array_column(tableroDiaE($e['c2'])['avance'], 'puesto'))->toBe(['Colegio Central', 'Instituto Sur']);
    });

    it('sin mesas definidas no hay porcentaje de mesas', function () {
        $admin = Usuario::factory()->admin()->create();
        Puesto::factory()->create(['mesas' => null]);

        expect(tableroDiaE($admin))->toMatchArray([
            'mesas_total' => 0, 'mesas_reportadas' => 0, 'porcentaje_mesas' => null, 'consolidado' => [], 'reportes' => [],
        ]);
    });

    it('sin votos válidos el porcentaje es 0', function () {
        $e = escenarioDiaE();
        DB::table('reporte_votos')->update(['votos' => 0]);
        ReporteMesa::query()->update(['blanco' => 0]);

        expect(array_column(tableroDiaE($e['admin'])['consolidado'], 'porcentaje'))->toBe([0, 0]);
    });

    it('la lista trae a lo más 400 reportes (los más recientes) y el total', function () {
        $admin = Usuario::factory()->admin()->create();
        $testigo = Testigo::factory()->create();
        $base = CarbonImmutable::parse('2026-10-25 08:00', 'America/Bogota');
        ReporteMesa::query()->insert(array_map(fn (int $mesa) => [
            'testigo_id' => $testigo->id, 'puesto_id' => $testigo->puesto_id, 'mesa' => $mesa, 'votos_urna' => 0,
            'foto' => "e14/{$mesa}.jpg", 'enviado_por' => $admin->id, 'creado_en' => $base->addSeconds($mesa)->utc()->format('Y-m-d H:i:s.v'),
        ], range(1, 401)));

        $t = tableroDiaE($admin);

        expect($t['reportes'])->toHaveCount(400)
            ->and($t['total_reportes'])->toBe(401)
            ->and($t['mesas_reportadas'])->toBe(401)
            ->and($t['reportes'][0]['mesa'])->toBe(401)
            ->and($t['reportes'][399]['mesa'])->toBe(2);
    });

    it('sin candidatos, la página dice si quien mira es el administrador', function () {
        $admin = Usuario::factory()->admin()->create();

        ingresarComo($admin)->get(route('diae.index'))->assertInertia(fn (Assert $p) => $p
            ->component('DiaE/Index')
            ->where('admin', true)
            ->where('tablero.candidatos', 0));
        ingresarComo(Usuario::factory()->coordinador()->create())->get(route('diae.index'))
            ->assertInertia(fn (Assert $p) => $p->where('admin', false));
    });

    it('un líder, un testigo y un encuestador no ven el tablero (403)', function (string $rol) {
        $usuario = $rol === 'testigo' ? testigoQueReporta() : Usuario::factory()->{$rol}()->create();

        ingresarComo($usuario)->get(route('diae.index'))->assertForbidden();
    })->with(['lider', 'testigo', 'encuestador']);

    it('el soporte ve el tablero como el administrador', function () {
        escenarioDiaE();

        expect(tableroDiaE(Usuario::factory()->soporte()->create())['total_reportes'])->toBe(4);
    });

    it('responde en menos de 1 s con 2.000 reportes (RNF-02)', function () {
        $admin = Usuario::factory()->admin()->create();
        Candidato::factory()->count(8)->create();
        $testigos = Puesto::factory()->count(20)->create(['mesas' => 100])
            ->map(fn (Puesto $p) => Testigo::factory()->create(['puesto_id' => $p->id]));
        $filas = [];

        foreach ($testigos as $testigo) {
            foreach (range(1, 100) as $mesa) {
                $filas[] = [
                    'testigo_id' => $testigo->id, 'puesto_id' => $testigo->puesto_id, 'mesa' => $mesa, 'votos_urna' => 200,
                    'blanco' => 3, 'nulos' => 2, 'no_marcados' => 1, 'foto' => 'e14/x.jpg', 'enviado_por' => $admin->id,
                ];
            }
        }

        foreach (array_chunk($filas, 500) as $lote) {
            ReporteMesa::query()->insert($lote);
        }

        DB::statement('insert into reporte_votos (reporte_id, candidato_id, votos) select r.id, c.id, 24 from reportes_mesa r cross join candidatos c');
        paginaDiaE($admin); // calentar

        $inicio = microtime(true);
        $t = tableroDiaE($admin);
        $duracion = microtime(true) - $inicio;

        expect($t['total_reportes'])->toBe(2000)
            ->and($t['mesas_reportadas'])->toBe(2000)
            ->and($duracion)->toBeLessThan(1.0);
    });
});

describe('RF-DIA-08 Detalle y foto del reporte', function () {
    it('el detalle trae los votos por candidato y las alertas', function () {
        $e = escenarioDiaE();
        $e['R1']->update(['sufragantes' => 80, 'observaciones' => 'Sin novedad']);

        $detalle = paginaDiaE($e['admin'], ['reporte' => $e['R1']->id])['reporte'];

        expect($detalle)->toBe([
            'id' => $e['R1']->id, 'puesto' => 'Colegio Central', 'municipio' => 'San Martín (Meta)', 'mesa' => 1,
            'testigo' => 'Testigo Uno', 'telefono' => '3000000001', 'hora' => '2026-10-25T08:00:00-05:00',
            'alertas' => [
                'Hay más votos en la urna (90) que sufragantes (80).',
                'Otro testigo reportó cifras distintas para esta misma mesa.',
            ],
            'sufragantes' => 80, 'votos_urna' => 90,
            'votos' => [['nombre' => 'Lista A', 'votos' => 50], ['nombre' => 'Lista B', 'votos' => 30]],
            'blanco' => 5, 'nulos' => 3, 'no_marcados' => 2, 'observaciones' => 'Sin novedad',
            'foto' => route('diae.foto', $e['R1']->id, false),
        ]);
    });

    it('sin ?reporte el detalle no se calcula', function () {
        $e = escenarioDiaE();

        expect(paginaDiaE($e['admin'])['reporte'])->toBeNull();
    });

    it('un reporte fuera del alcance no existe (404)', function () {
        $e = escenarioDiaE();

        ingresarComo($e['c2'])->get(route('diae.index', ['reporte' => $e['R1']->id]))->assertNotFound();
    });

    it('el administrador ve la foto del E-14, privada y sin caché', function () {
        Storage::fake('local');
        $e = escenarioDiaE();
        Storage::disk('local')->put($e['R1']->foto, 'jpeg');

        $respuesta = ingresarComo($e['admin'])->get(route('diae.foto', $e['R1']))->assertOk();

        expect($respuesta->headers->get('Content-Type'))->toBe('image/jpeg')
            ->and($respuesta->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
            ->and($respuesta->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($respuesta->streamedContent())->toBe('jpeg');
    });

    it('la foto se entrega con el tipo de su extensión', function () {
        Storage::fake('local');
        $e = escenarioDiaE();
        $e['R1']->update(['foto' => 'e14/'.str_repeat('a', 32).'.png']);
        Storage::disk('local')->put($e['R1']->foto, 'png');

        expect(ingresarComo($e['admin'])->get(route('diae.foto', $e['R1']))->headers->get('Content-Type'))->toBe('image/png');
    });

    it('la foto de un reporte fuera del alcance no existe (404), ni la que falta en el disco', function () {
        Storage::fake('local');
        $e = escenarioDiaE();
        Storage::disk('local')->put($e['R1']->foto, 'jpeg');

        ingresarComo($e['c2'])->get(route('diae.foto', $e['R1']))->assertNotFound();
        ingresarComo($e['admin'])->get(route('diae.foto', $e['R2']))->assertNotFound();
    });

    it('el coordinador ve las fotos de sus testigos', function () {
        Storage::fake('local');
        $e = escenarioDiaE();
        Storage::disk('local')->put($e['R1']->foto, 'jpeg');

        ingresarComo($e['c1'])->get(route('diae.foto', $e['R1']))->assertOk();
    });

    it('un líder no ve fotos (403)', function () {
        $e = escenarioDiaE();

        ingresarComo(Usuario::factory()->lider()->create())->get(route('diae.foto', $e['R1']))->assertForbidden();
    });
});
