<?php

declare(strict_types=1);

use App\Models\Candidato;
use App\Models\Puesto;
use App\Models\ReporteMesa;
use App\Models\ReporteVoto;
use App\Models\Responsabilidad;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

describe('RF-DIA-01 Contexto del testigo', function () {
    it('un usuario testigo sin testigo enlazado no entra y se le indica comunicarse con la coordinación', function () {
        $usuario = Usuario::factory()->testigo()->create();

        ingresarComo($usuario)->get(route('mesas.index'))->assertForbidden()->assertInertia(fn (Assert $pagina) => $pagina
            ->component('error')
            ->where('descripcion', 'Su usuario no tiene un testigo activo. Comuníquese con la coordinación.'));
        ingresarComo($usuario)->getJson(route('mesas.datos'))
            ->assertForbidden()
            ->assertJson(['message' => 'Su usuario no tiene un testigo activo. Comuníquese con la coordinación.']);
    });

    it('un testigo retirado no entra aunque su usuario siga activo', function () {
        $usuario = testigoQueReporta(['activo' => false]);

        ingresarComo($usuario)->getJson(route('mesas.datos'))->assertForbidden();
        ingresarComo($usuario)->postJson(route('reportes.store'), [])->assertForbidden();
    });

    it('las mesas permitidas son las asignadas', function () {
        $usuario = testigoQueReporta(['mesas' => [2, 5]]);

        ingresarComo($usuario)->getJson(route('mesas.datos'))->assertOk()->assertJsonPath('mesas', [2, 5]);
    });

    it('sin mesas asignadas, todas las del puesto', function () {
        $usuario = testigoQueReporta(['mesas' => null], Puesto::factory()->create(['mesas' => 4]));

        ingresarComo($usuario)->getJson(route('mesas.datos'))->assertOk()->assertJsonPath('mesas', [1, 2, 3, 4]);
    });

    it('si el puesto no tiene mesas definidas, no hay límite (null)', function () {
        $usuario = testigoQueReporta(['mesas' => null], Puesto::factory()->create(['mesas' => null]));

        ingresarComo($usuario)->getJson(route('mesas.datos'))->assertOk()->assertJsonPath('mesas', null);
    });

    it('los demás roles no ven Mis mesas ni reportan (403)', function (string $rol) {
        $usuario = Usuario::factory()->{$rol}()->create();

        ingresarComo($usuario)->get(route('mesas.index'))->assertForbidden();
        ingresarComo($usuario)->getJson(route('mesas.datos'))->assertForbidden();
        ingresarComo($usuario)->getJson(route('mesas.show', 1))->assertForbidden();
        ingresarComo($usuario)->postJson(route('reportes.store'), [])->assertForbidden();
    })->with(['admin', 'coordinador', 'lider', 'encuestador', 'soporte']);
});

describe('RF-DIA-02 Mis mesas', function () {
    it('muestra el testigo, sus mesas, sus reportes del puesto y solo los candidatos activos en orden', function () {
        $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id, 'mesas' => 6]);
        $responsabilidad = Responsabilidad::factory()->create(['nombre' => 'Testigo de mesa']);
        $usuario = testigoQueReporta([
            'nombre_completo' => 'Ana Ruiz', 'mesas' => [1, 2, 3], 'responsabilidad_id' => $responsabilidad->id,
        ], $puesto);
        $testigo = $usuario->testigo()->firstOrFail();
        $b = Candidato::factory()->create(['nombre' => 'Lista B', 'orden' => 2]);
        $a = Candidato::factory()->create(['nombre' => 'Lista A', 'orden' => 1]);
        Candidato::factory()->create(['nombre' => 'Retirada', 'orden' => 3, 'activo' => false]);
        $propio = ReporteMesa::factory()->create([
            'testigo_id' => $testigo->id, 'puesto_id' => $puesto->id, 'mesa' => 2, 'votos_urna' => 207, 'cliente_id' => 'abc-12345',
            'enviado_por' => $usuario->id, 'creado_en' => CarbonImmutable::parse('2026-10-25 13:05:00', 'UTC'),
        ]);
        // De otro testigo en la misma mesa, y propio pero de un puesto anterior: no salen.
        ReporteMesa::factory()->create(['puesto_id' => $puesto->id, 'mesa' => 2]);
        ReporteMesa::factory()->create(['testigo_id' => $testigo->id, 'puesto_id' => Puesto::factory(), 'mesa' => 1, 'enviado_por' => $usuario->id]);

        $esperado = [
            'testigo' => [
                'nombre' => 'Ana Ruiz', 'puesto' => 'Colegio Central', 'municipio' => sanMartin()->nombre,
                'responsabilidad' => 'Testigo de mesa', 'mesas_asignadas' => '1, 2, 3',
            ],
            'mesas' => [1, 2, 3],
            'reportes' => [['id' => $propio->id, 'mesa' => 2, 'votos_urna' => 207, 'hora' => '2026-10-25T08:05:00-05:00', 'cliente_id' => 'abc-12345']],
            'candidatos' => [['id' => $a->id, 'nombre' => 'Lista A'], ['id' => $b->id, 'nombre' => 'Lista B']],
        ];

        ingresarComo($usuario)->getJson(route('mesas.datos'))->assertOk()->assertExactJson($esperado);

        ingresarComo($usuario)->get(route('mesas.index'))->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
            ->component('Mesas/Index')
            ->where('testigo', $esperado['testigo'])
            ->where('mesas', $esperado['mesas'])
            ->where('reportes', $esperado['reportes'])
            ->where('candidatos', $esperado['candidatos']));
    });

    it('la hora de un reporte corregido es la de la corrección', function () {
        $usuario = testigoQueReporta();
        $testigo = $usuario->testigo()->firstOrFail();
        ReporteMesa::factory()->create([
            'testigo_id' => $testigo->id, 'puesto_id' => $testigo->puesto_id, 'enviado_por' => $usuario->id,
            'creado_en' => CarbonImmutable::parse('2026-10-25 13:05:00', 'UTC'),
            'actualizado_en' => CarbonImmutable::parse('2026-10-25 15:40:00', 'UTC'),
        ]);

        ingresarComo($usuario)->getJson(route('mesas.datos'))->assertJsonPath('reportes.0.hora', '2026-10-25T10:40:00-05:00');
    });

    it('sin asignación ni candidatos: mesas asignadas en null y candidatos vacíos', function () {
        $usuario = testigoQueReporta(['mesas' => null]);

        ingresarComo($usuario)->getJson(route('mesas.datos'))
            ->assertJsonPath('testigo.mesas_asignadas', null)
            ->assertJsonPath('candidatos', []);
    });
});

describe('RF-DIA-03 Detalle de mi mesa', function () {
    it('devuelve su reporte de esa mesa con los votos y sin la foto ni ids internos', function () {
        [$a, $b] = candidatosE14();
        $usuario = testigoQueReporta();
        $testigo = $usuario->testigo()->firstOrFail();
        $reporte = ReporteMesa::factory()->create([
            'testigo_id' => $testigo->id, 'puesto_id' => $testigo->puesto_id, 'mesa' => 3, 'enviado_por' => $usuario->id,
            'sufragantes' => 300, 'votos_urna' => 207, 'blanco' => 4, 'nulos' => 2, 'no_marcados' => 1, 'cliente_id' => 'cli-0001',
            'observaciones' => 'Sin novedad', 'creado_en' => CarbonImmutable::parse('2026-10-25 13:05:00.123', 'UTC'),
        ]);
        ReporteVoto::query()->insert([
            ['reporte_id' => $reporte->id, 'candidato_id' => $b->id, 'votos' => 80],
            ['reporte_id' => $reporte->id, 'candidato_id' => $a->id, 'votos' => 120],
        ]);

        $json = ingresarComo($usuario)->getJson(route('mesas.show', 3))->assertOk()->json('reporte');

        expect($json)->toMatchArray([
            'id' => $reporte->id, 'puesto_id' => $testigo->puesto_id, 'mesa' => 3, 'sufragantes' => 300, 'votos_urna' => 207,
            'blanco' => 4, 'nulos' => 2, 'no_marcados' => 1, 'observaciones' => 'Sin novedad', 'cliente_id' => 'cli-0001',
            'actualizado_en' => null, 'hora' => '2026-10-25T08:05:00-05:00',
            'votos' => [['candidato_id' => $a->id, 'votos' => 120], ['candidato_id' => $b->id, 'votos' => 80]],
        ])->and($json)->not->toHaveKeys(['foto', 'testigo_id', 'enviado_por']);
    });

    it('sin reporte propio de esa mesa devuelve null, aunque otro testigo la haya reportado', function () {
        $usuario = testigoQueReporta();
        ReporteMesa::factory()->create(['puesto_id' => $usuario->testigo()->value('puesto_id'), 'mesa' => 1]);

        ingresarComo($usuario)->getJson(route('mesas.show', 1))->assertOk()->assertExactJson(['reporte' => null]);
    });

    it('el número de mesa debe ser un número', function () {
        ingresarComo(testigoQueReporta())->getJson('/mis-mesas/abc')->assertNotFound();
    });
});
