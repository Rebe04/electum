<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array<string, mixed> */
function campoDe(Consulta $consulta, Usuario $admin): array
{
    $campo = null;
    ingresarComo($admin)->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'campo']))
        ->assertOk()
        ->assertInertia(function (Assert $p) use (&$campo) {
            $campo = $p->toArray()['props']['campo'];
        });

    return $campo;
}

describe('RF-CON-06 Trabajo de campo (escenario Q)', function () {
    it('calcula los KPIs, el avance por barrio y el de cada encuestador, con "hoy" en hora de Colombia', function () {
        $q = escenarioQ();

        $campo = campoDe($q['consulta'], $q['admin']);

        expect($campo['kpis'])->toBe(['recibidas' => 42, 'meta' => 100, 'avance' => 42, 'encuestadores_con_alertas' => 2, 'anuladas' => 10])
            ->and($campo['barrios'])->toBe([
                ['barrio_id' => $q['centro']->id, 'nombre' => 'Centro', 'meta' => 50, 'hechas' => 32, 'pct' => 64],
                ['barrio_id' => $q['norte']->id, 'nombre' => 'Norte', 'meta' => 20, 'hechas' => 6, 'pct' => 30],
                ['barrio_id' => $q['sur']->id, 'nombre' => 'Sur', 'meta' => 30, 'hechas' => 4, 'pct' => 13.3],
            ])
            ->and($campo['encuestadores'])->toBe([
                ['id' => $q['e1']->id, 'encuestador' => 'E-001 · Elena Ruiz', 'barrios' => 'Centro, Norte', 'hoy' => 6, 'total' => 36, 'meta' => 60, 'alertas' => ['6 o más consultas en 10 minutos']],
                ['id' => $q['e2']->id, 'encuestador' => 'E-002 · Mario Díaz', 'barrios' => 'Centro, Sur', 'hoy' => 4, 'total' => 6, 'meta' => 40, 'alertas' => ['respuestas idénticas seguidas (4 o más)']],
            ]);
    });

    it('marca las 6 de Norte y las 4 idénticas de Sur, agrupadas por encuestador; las anuladas no cuentan', function () {
        $q = escenarioQ();

        $alertas = campoDe($q['consulta'], $q['admin'])['alertas'];

        expect(array_column($alertas, 'encuestador'))->toBe(['E-001 · Elena Ruiz', 'E-002 · Mario Díaz'])
            ->and(array_column($alertas, 'total'))->toBe([6, 4])
            ->and(array_map(fn (array $r) => [$r['hora'], $r['barrio'], $r['respuestas'], $r['motivos']], $alertas[0]['respuestas']))->toBe([
                ['10-20 09:00', 'Norte', 'Totalmente decidido · Empleo · 18–29', ['6 o más consultas en 10 minutos']],
                ['10-20 09:01', 'Norte', 'Totalmente decidido · Empleo · 30–44', ['6 o más consultas en 10 minutos']],
                ['10-20 09:02', 'Norte', 'Totalmente decidido · Empleo · 45–59', ['6 o más consultas en 10 minutos']],
                ['10-20 09:03', 'Norte', 'Totalmente decidido · Empleo · 60 o más', ['6 o más consultas en 10 minutos']],
                ['10-20 09:04', 'Norte', 'Puede cambiar · Vías · 18–29', ['6 o más consultas en 10 minutos']],
                ['10-20 09:05', 'Norte', 'Puede cambiar · Vías · 30–44', ['6 o más consultas en 10 minutos']],
            ])
            ->and(array_map(fn (array $r) => [$r['hora'], $r['motivos']], $alertas[1]['respuestas']))->toBe([
                ['10-20 10:00', ['4 respuestas idénticas seguidas']],
                ['10-20 10:20', ['4 respuestas idénticas seguidas']],
                ['10-20 10:40', ['4 respuestas idénticas seguidas']],
                ['10-20 11:00', ['4 respuestas idénticas seguidas']],
            ]);
    });

    it('no muestra la intención de voto ni la segunda opción de una respuesta suelta (RN-19)', function () {
        $q = escenarioQ();

        $campo = campoDe($q['consulta'], $q['admin']);
        $sueltas = [...array_merge(...array_column($campo['alertas'], 'respuestas')), ...$campo['anuladas']];

        expect($sueltas)->not->toBeEmpty();

        foreach ($sueltas as $respuesta) {
            // Candidatos y "Ninguna" del escenario Q: solo pueden venir de la intención o la segunda opción.
            expect($respuesta['respuestas'])->not->toMatch('/\b(Ana|Beto|Carla|Ninguna)\b/u');
        }
    });

    it('lista las anuladas con su motivo', function () {
        $q = escenarioQ();

        $anuladas = campoDe($q['consulta'], $q['admin'])['anuladas'];

        // De la más reciente a la más antigua.
        expect($anuladas)->toHaveCount(10)
            ->and($anuladas[0]['hora'])->toBe('10-20 12:09')
            ->and($anuladas[9])->toBe([
                'id' => $q['anuladas'][0],
                'hora' => '10-20 12:00',
                'barrio' => 'Sur',
                'encuestador' => 'E-002 · Mario Díaz',
                'respuestas' => 'No ha decidido · Salud · 60 o más',
                'motivo' => 'Inventadas',
            ]);
    });

    it('sin asignaciones ni respuestas: todo en cero y el avance vacío', function () {
        $consulta = Consulta::factory()->create();

        expect(campoDe($consulta, adminConsultas()))->toBe([
            'kpis' => ['recibidas' => 0, 'meta' => 0, 'avance' => null, 'encuestadores_con_alertas' => 0, 'anuladas' => 0],
            'barrios' => [],
            'encuestadores' => [],
            'alertas' => [],
            'anuladas' => [],
        ]);
    });

    it('las respuestas de una asignación quitada cuentan en recibidas, no en el avance del barrio', function () {
        $consulta = Consulta::factory()->create();
        $asignacion = ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id, 'meta' => 10]);
        ConsultaRespuesta::factory()->count(2)->create(['consulta_id' => $consulta->id, 'encuestador_id' => $asignacion->encuestador_id, 'barrio_id' => $asignacion->barrio_id]);
        ConsultaRespuesta::factory()->create(['consulta_id' => $consulta->id]);

        $campo = campoDe($consulta, adminConsultas());

        expect($campo['kpis']['recibidas'])->toBe(3)
            ->and($campo['kpis']['avance'])->toBe(30)
            ->and($campo['barrios'][0]['hechas'])->toBe(2);
    });

    it('a la pantalla llegan hasta 200 marcadas por encuestador y las 200 anuladas más recientes', function () {
        $consulta = Consulta::factory()->create();
        $e = Usuario::factory()->encuestador()->create();
        $barrio = Barrio::factory()->create();
        $inicio = CarbonImmutable::parse('2026-10-20 08:00', 'America/Bogota');
        $filas = fn (int $n, bool $anulada) => array_map(fn (int $i) => [
            'consulta_id' => $consulta->id, 'encuestador_id' => $e->id, 'barrio_id' => $barrio->id,
            'intencion' => 'Ana', 'segunda' => 'Ninguna', 'decision' => 'Puede cambiar', 'problema' => 'Empleo',
            'edad' => ['18–29', '30–44'][$i % 2], 'cliente_id' => ($anulada ? 'a' : 'v').str_pad((string) $i, 10, '0', STR_PAD_LEFT),
            'capturada_en' => $inicio->addSeconds($i)->utc(), 'recibida_en' => $inicio->utc(),
            'anulada' => $anulada, 'motivo_anulacion' => $anulada ? 'x' : null,
        ], range(0, $n - 1));
        ConsultaRespuesta::query()->insert($filas(205, false));
        ConsultaRespuesta::query()->insert($filas(205, true));

        $campo = campoDe($consulta, adminConsultas());

        expect($campo['alertas'][0]['total'])->toBe(205)
            ->and($campo['alertas'][0]['respuestas'])->toHaveCount(200)
            ->and($campo['anuladas'])->toHaveCount(200)
            ->and($campo['kpis']['anuladas'])->toBe(205);
    });

    it('no se calcula en otras pestañas ni se audita', function () {
        $q = escenarioQ();

        ingresarComo($q['admin'])->get(route('consultas.show', ['consulta' => $q['consulta'], 'pestana' => 'configuracion']))
            ->assertInertia(fn (Assert $p) => $p->where('campo', null));
        campoDe($q['consulta'], $q['admin']);

        expect(detallesDeAuditoria('consulta_resultados_vistos'))->toBe([]);
    });
});

/**
 * @param  list<string>  $horas  hora local de cada respuesta del mismo encuestador
 * @param  array<int, array<string, string>>  $respuestas
 * @return array<int, array<string, mixed>>
 */
function conHoras(array $horas, array $respuestas = []): array
{
    $consulta = Consulta::factory()->create(['candidatos' => ['Ana', 'Beto'], 'problemas' => ['Empleo', 'Vías']]);
    $e = Usuario::factory()->encuestador()->create();
    $centro = Barrio::query()->firstOrCreate(['nombre' => 'Centro', 'municipio_id' => sanMartin()->id]);
    $norte = Barrio::query()->firstOrCreate(['nombre' => 'Norte', 'municipio_id' => sanMartin()->id]);

    foreach ($horas as $i => $hora) {
        ConsultaRespuesta::factory()->create([
            'consulta_id' => $consulta->id, 'encuestador_id' => $e->id,
            'barrio_id' => ($respuestas[$i]['barrio'] ?? 'Centro') === 'Norte' ? $norte->id : $centro->id,
            'intencion' => $respuestas[$i]['intencion'] ?? 'Ana',
            'edad' => $respuestas[$i]['edad'] ?? ['18–29', '30–44'][$i % 2],
            'capturada_en' => CarbonImmutable::parse("2026-10-20 {$hora}", 'America/Bogota')->utc(),
        ]);
    }

    return campoDe($consulta, adminConsultas())['alertas'];
}

describe('RF-CON-07 Alertas de calidad: bordes', function () {
    it('la ventana de 10 minutos incluye ambos extremos', function () {
        $alertas = conHoras(['09:00', '09:02', '09:04', '09:06', '09:08', '09:10']);

        expect($alertas[0]['respuestas'] ?? [])->toHaveCount(6);
    });

    it('6 respuestas en 10 minutos y 1 segundo no son alerta', function () {
        expect(conHoras(['09:00:00', '09:02', '09:04', '09:06', '09:08', '09:10:01']))->toBe([]);
    });

    it('3 idénticas seguidas no son alerta; 5 sí, con su número; otro barrio corta la racha', function () {
        $iguales = fn (int $n, string $barrio = 'Centro') => array_fill(0, $n, ['edad' => '18–29', 'barrio' => $barrio]);
        $horas = fn (int $n) => array_map(fn (int $i) => sprintf('%02d:00', 8 + $i), range(0, $n - 1));

        expect(conHoras($horas(3), $iguales(3)))->toBe([]);
        expect(array_column(conHoras($horas(5), $iguales(5))[0]['respuestas'], 'motivos'))->toBe(array_fill(0, 5, ['5 respuestas idénticas seguidas']));
        expect(conHoras($horas(4), [...$iguales(2), ['edad' => '18–29', 'barrio' => 'Norte'], ...$iguales(1)]))->toBe([]);
    });

    it('una respuesta con las dos alertas lleva ambos motivos', function () {
        $alertas = conHoras(['09:00', '09:01', '09:02', '09:03', '09:04', '09:05'], array_fill(0, 6, ['edad' => '18–29']));

        expect($alertas[0]['respuestas'][0]['motivos'])->toBe(['6 o más consultas en 10 minutos', '6 respuestas idénticas seguidas']);
    });
});
