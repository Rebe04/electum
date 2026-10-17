<?php

declare(strict_types=1);

use App\Models\Referido;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  array<string, mixed>  $consulta
 * @return TestResponse<Response>
 */
function verInforme(Usuario $como, array $consulta = []): TestResponse
{
    return ingresarComo($como)->get(route('informes.index', $consulta));
}

/**
 * Props del resumen.
 *
 * @param  array<string, mixed>  $consulta
 * @return array<string, mixed>
 */
function resumenDe(Usuario $como, array $consulta = []): array
{
    $resumen = [];
    verInforme($como, $consulta)->assertOk()->assertInertia(function (Assert $p) use (&$resumen) {
        $p->component('Informes/Index')->where('tipo', 'resumen');
        $resumen = $p->toArray()['props']['resumen'];
    });

    return $resumen;
}

/**
 * Días con registros de `por_dia` (fecha => cantidad).
 *
 * @param  array<string, mixed>  $resumen
 * @return array<string, int>
 */
function diasConRegistros(array $resumen): array
{
    /** @var list<array{fecha: string, registros: int}> $dias */
    $dias = $resumen['por_dia'];

    return collect($dias)->filter(fn (array $dia) => $dia['registros'] > 0)
        ->mapWithKeys(fn (array $dia) => [$dia['fecha'] => $dia['registros']])->all();
}

describe('RF-INF-02 Resumen (escenario I)', function () {
    it('el administrador cuenta todo lo activo de la campaña', function () {
        $e = escenarioInformes();
        $resumen = resumenDe($e['usuarios']['A-001']);

        expect($resumen)->toMatchArray([
            'registros' => 6, 'personas' => 4, 'personas_duplicadas' => 1, 'sin_mesa' => 2,
            'hoy' => 5, 'ultimos_7_dias' => 5,
            'equipo' => ['total' => 5, 'con_registros' => 4, 'activos_24h' => 1],
        ])->and(diasConRegistros($resumen))->toBe(['2026-10-07' => 1, '2026-10-17' => 5]);
    });

    it('el coordinador cuenta lo suyo y lo de sus líderes', function () {
        $e = escenarioInformes();
        $resumen = resumenDe($e['usuarios']['C-001']);

        expect($resumen)->toMatchArray([
            'registros' => 4, 'personas' => 3, 'personas_duplicadas' => 1, 'sin_mesa' => 1,
            'hoy' => 3, 'ultimos_7_dias' => 3,
            'equipo' => ['total' => 3, 'con_registros' => 3, 'activos_24h' => 1],
        ])->and(diasConRegistros($resumen))->toBe(['2026-10-07' => 1, '2026-10-17' => 3]);
    });

    it('el líder ve "Mi resumen": cuántas de sus personas tiene otro líder, sin saber quién, y sin equipo', function () {
        $e = escenarioInformes();
        $resumen = resumenDe($e['usuarios']['L-003']);

        expect($resumen)->toMatchArray([
            'registros' => 2, 'personas' => 2, 'personas_duplicadas' => 1, 'sin_mesa' => 1,
            'hoy' => 2, 'ultimos_7_dias' => 2, 'equipo' => null,
        ])->and(diasConRegistros($resumen))->toBe(['2026-10-17' => 2]);
    });

    it('trae 30 días locales, del más antiguo a hoy, con ceros', function () {
        $e = escenarioInformes();
        $dias = resumenDe($e['usuarios']['A-001'])['por_dia'];

        expect($dias)->toHaveCount(30)
            ->and($dias[0])->toBe(['fecha' => '2026-09-18', 'registros' => 0])
            ->and($dias[29])->toBe(['fecha' => '2026-10-17', 'registros' => 5])
            ->and(array_sum(array_column($dias, 'registros')))->toBe(6);
    });

    it('"hoy" es el día de Colombia: un registro de las 23:30 de ayer (04:30 UTC de hoy) no cuenta', function () {
        $e = escenarioInformes();
        Referido::factory()->de($e['usuarios']['L-001'])->create([
            'creado_en' => CarbonImmutable::parse('2026-10-16 23:30', 'America/Bogota'),
        ]);

        $resumen = resumenDe($e['usuarios']['A-001']);

        expect($resumen['hoy'])->toBe(5)
            ->and(diasConRegistros($resumen))->toBe(['2026-10-07' => 1, '2026-10-16' => 1, '2026-10-17' => 5]);
    });

    it('los últimos 7 días son 7 × 24 horas hacia atrás desde ahora', function () {
        $e = escenarioInformes();
        Referido::factory()->de($e['usuarios']['L-001'])->create(['creado_en' => now()->subDays(7)->addMinute()]);
        Referido::factory()->de($e['usuarios']['L-001'])->create(['creado_en' => now()->subDays(7)->subMinute()]);

        expect(resumenDe($e['usuarios']['A-001'])['ultimos_7_dias'])->toBe(6);
    });

    it('el equipo no depende de los filtros', function () {
        $e = escenarioInformes();
        $resumen = resumenDe($e['usuarios']['A-001'], ['municipio' => $e['granada']->id]);

        expect($resumen)->toMatchArray([
            'registros' => 2, 'personas' => 2, 'personas_duplicadas' => 1, 'sin_mesa' => 1,
            'equipo' => ['total' => 5, 'con_registros' => 4, 'activos_24h' => 1],
        ]);
    });

    it('el soporte ve el resumen del administrador y no cuenta en el equipo', function () {
        $e = escenarioInformes();
        $soporte = Usuario::factory()->soporte()->create(['ultimo_acceso' => now()]);

        expect(resumenDe($soporte))->toMatchArray([
            'registros' => 6, 'equipo' => ['total' => 5, 'con_registros' => 4, 'activos_24h' => 1],
        ]);
    });
});

describe('RF-INF-01 Filtros comunes', function () {
    it('el líder también filtra por municipio, barrio y puesto, dentro de lo suyo', function () {
        $e = escenarioInformes();
        $lider = $e['usuarios']['L-001'];

        expect(resumenDe($lider, ['municipio' => $e['sanMartin']->id])['registros'])->toBe(2)
            ->and(resumenDe($lider, ['municipio' => $e['granada']->id])['registros'])->toBe(0)
            ->and(resumenDe($lider, ['barrio' => $e['esperanza']->id])['registros'])->toBe(0)
            ->and(resumenDe($lider, ['puesto' => $e['puesto']->id])['registros'])->toBe(2);
    });

    it('al líder se le ignoran los filtros de líder y coordinador', function () {
        $e = escenarioInformes();

        verInforme($e['usuarios']['L-001'], ['lider' => $e['usuarios']['L-003']->id, 'coordinador' => $e['usuarios']['C-002']->id])
            ->assertInertia(fn (Assert $p) => $p
                ->where('resumen.registros', 2)
                ->where('filtros', ['municipio' => null, 'barrio' => null, 'puesto' => null, 'lider' => null, 'coordinador' => null]));
    });

    it('el coordinador filtra por líder pero no por coordinador', function () {
        $e = escenarioInformes();
        $c1 = $e['usuarios']['C-001'];

        expect(resumenDe($c1, ['lider' => $e['usuarios']['L-001']->id])['registros'])->toBe(2)
            ->and(resumenDe($c1, ['coordinador' => $e['usuarios']['C-002']->id])['registros'])->toBe(4)
            // Un líder de otro coordinador no amplía el alcance.
            ->and(resumenDe($c1, ['lider' => $e['usuarios']['L-003']->id])['registros'])->toBe(0);
    });

    it('el administrador filtra por coordinador: él y los líderes que hoy tiene', function () {
        $e = escenarioInformes();

        expect(resumenDe($e['usuarios']['A-001'], ['coordinador' => $e['usuarios']['C-001']->id])['registros'])->toBe(4)
            ->and(resumenDe($e['usuarios']['A-001'], ['coordinador' => $e['usuarios']['C-002']->id])['registros'])->toBe(2);
    });

    it('los filtros se combinan', function () {
        $e = escenarioInformes();

        expect(resumenDe($e['usuarios']['A-001'], ['coordinador' => $e['usuarios']['C-001']->id, 'barrio' => $e['esperanza']->id])['registros'])->toBe(1);
    });

    it('ignora valores que no son enteros positivos y los filtros que no son de informes', function () {
        $e = escenarioInformes();

        verInforme($e['usuarios']['A-001'], ['municipio' => 'abc', 'barrio' => '0', 'puesto' => '-3', 'lider' => '1.5', 'q' => 'María', 'sin_mesa' => '1', 'estado' => 'todos'])
            ->assertInertia(fn (Assert $p) => $p
                ->where('resumen.registros', 6)
                ->where('filtros', ['municipio' => null, 'barrio' => null, 'puesto' => null, 'lider' => null, 'coordinador' => null]));
    });
});

describe('RF-INF-03 Pestañas por rol', function () {
    it('cada rol recibe sus pestañas, en orden', function (string $codigo, array $tipos) {
        $e = escenarioInformes();

        verInforme($e['usuarios'][$codigo])->assertInertia(fn (Assert $p) => $p
            ->where('tipos', fn (Collection $recibidos) => $recibidos->pluck('tipo')->all() === $tipos));
    })->with([
        'admin' => ['A-001', ['resumen', 'municipios', 'barrios', 'puestos', 'mesas', 'lideres', 'coordinadores', 'duplicados', 'sin_mesa']],
        'coordinador' => ['C-001', ['resumen', 'municipios', 'barrios', 'puestos', 'mesas', 'lideres', 'duplicados', 'sin_mesa']],
        'líder' => ['L-001', ['resumen', 'municipios', 'barrios', 'puestos', 'mesas', 'sin_mesa']],
    ]);

    it('un tipo inexistente o no permitido para el rol no existe (404)', function (string $codigo, string $tipo) {
        $e = escenarioInformes();

        verInforme($e['usuarios'][$codigo], ['tipo' => $tipo])->assertNotFound();
    })->with([
        'tipo inventado' => ['A-001', 'inventado'],
        'base no se ve en pantalla' => ['A-001', 'base'],
        'coordinador en por coordinador' => ['C-001', 'coordinadores'],
        'líder en por líder' => ['L-001', 'lideres'],
        'líder en duplicados' => ['L-001', 'duplicados'],
    ]);

    it('limita las visitas a 60 por minuto por usuario', function () {
        $admin = Usuario::factory()->admin()->create();

        foreach (range(1, 60) as $n) {
            verInforme($admin, ['tipo' => 'barrios'])->assertOk();
        }

        verInforme($admin, ['tipo' => 'barrios'])->assertTooManyRequests();
        verInforme(Usuario::factory()->admin()->create(), ['tipo' => 'barrios'])->assertOk();
    });

    it('el testigo y el encuestador no entran', function (string $rol) {
        verInforme(Usuario::factory()->{$rol}()->create())->assertForbidden();
    })->with(['testigo' => ['testigo'], 'encuestador' => ['encuestador']]);
});

describe('RF-INF-01 Opciones de los filtros', function () {
    it('el líder no recibe líderes ni coordinadores; el coordinador recibe sus líderes', function () {
        $e = escenarioInformes();

        verInforme($e['usuarios']['L-001'])->assertInertia(fn (Assert $p) => $p
            ->where('catalogos.lideres', [])->where('catalogos.coordinadores', []));
        verInforme($e['usuarios']['C-001'])->assertInertia(fn (Assert $p) => $p
            ->where('catalogos.lideres', fn (Collection $lideres) => $lideres->pluck('codigo')->all() === ['C-001', 'L-001', 'L-002', 'L-004'])
            ->where('catalogos.coordinadores', []));
        verInforme($e['usuarios']['A-001'])->assertInertia(fn (Assert $p) => $p
            ->where('catalogos.coordinadores', fn (Collection $coordinadores) => $coordinadores->pluck('codigo')->all() === ['C-001', 'C-002']));
    });
});
