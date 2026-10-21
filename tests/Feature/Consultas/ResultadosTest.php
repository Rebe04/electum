<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use App\Queries\ResultadosConsulta;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Props de la pestaña pedida (resultados o mapa) con los filtros dados.
 *
 * @param  array<string, string|int>  $filtros
 * @return array<string, mixed>
 */
function pestanaDe(Consulta $consulta, Usuario $admin, string $pestana, array $filtros = []): array
{
    $props = [];
    ingresarComo($admin)->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => $pestana, ...$filtros]))
        ->assertOk()
        ->assertInertia(function (Assert $p) use (&$props) {
            $props = $p->toArray()['props'];
        });

    return $props;
}

/**
 * @param  array<int, array{opcion: string, n: int, pct: float|int}>  $filas
 * @return list<array{string, int, float}>
 */
function opciones(array $filas): array
{
    return array_values(array_map(fn (array $f): array => [$f['opcion'], $f['n'], (float) $f['pct']], $filas));
}

describe('RF-CON-08 Resultados (escenario Q)', function () {
    it('cuenta 42 válidas con margen de 15,1 y las distribuciones de las 5 preguntas', function () {
        $q = escenarioQ();

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];

        expect($r['n'])->toBe(42)
            ->and((float) $r['margen'])->toBe(15.1)
            ->and($r['confianza'])->toBe(95)
            ->and(opciones($r['intencion']))->toBe([['Ana', 20, 47.6], ['Beto', 16, 38.1], ['Carla', 6, 14.3]])
            ->and(opciones($r['segunda']))->toBe([['Ana', 16, 38.1], ['Beto', 14, 33.3], ['Carla', 6, 14.3], ['Ninguna', 6, 14.3]])
            ->and(opciones($r['decision']))->toBe([['Totalmente decidido', 23, 54.8], ['Puede cambiar', 15, 35.7], ['No ha decidido', 4, 9.5]])
            ->and(opciones($r['problema']))->toBe([['Empleo', 21, 50.0], ['Vías', 14, 33.3], ['Salud', 7, 16.7]]);
    });

    it('da los 4 rangos de edad con los 3 primeros en intención de cada uno', function () {
        $q = escenarioQ();

        $edad = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados']['edad'];

        expect(array_map(fn (array $e) => [$e['edad'], $e['n'], (float) $e['pct'], opciones($e['intencion'])], $edad))->toBe([
            ['18–29', 14, 33.3, [['Ana', 8, 57.1], ['Beto', 5, 35.7], ['Carla', 1, 7.1]]],
            ['30–44', 10, 23.8, [['Beto', 5, 50.0], ['Ana', 4, 40.0], ['Carla', 1, 10.0]]],
            ['45–59', 9, 21.4, [['Ana', 4, 44.4], ['Beto', 3, 33.3], ['Carla', 2, 22.2]]],
            ['60 o más', 9, 21.4, [['Ana', 4, 44.4], ['Beto', 3, 33.3], ['Carla', 2, 22.2]]],
        ]);
    });

    it('calcula el voto blando por candidato y la segunda opción del voto blando de los rivales', function () {
        $q = escenarioQ();

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];

        expect(array_map(fn (array $b) => [$b['opcion'], $b['votantes'], $b['blandos'], (float) $b['pct']], $r['blando']))->toBe([
            ['Ana', 20, 7, 35.0], ['Beto', 16, 8, 50.0], ['Carla', 6, 4, 66.7],
        ])->and($r['segunda_blandos']['rivales'])->toBeTrue()
            ->and($r['segunda_blandos']['n'])->toBe(12)
            ->and(opciones($r['segunda_blandos']['opciones']))->toBe([['Ana', 6, 50.0], ['Ninguna', 6, 50.0]]);
    });

    it('por barrio: quién va adelante solo con 30 o más, ventaja, margen, voto blando y el candidato de la campaña', function () {
        $q = escenarioQ();

        $barrios = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados']['barrios'];

        expect(array_map(fn (array $b) => [$b['barrio'], $b['n'], (float) $b['margen'], $b['suficiente'], $b['lider'], (float) $b['pct_lider'], (float) $b['ventaja'], (float) $b['blando_pct'], (float) $b['propio_pct']], $barrios))->toBe([
            ['Centro', 32, 17.3, true, 'Beto', 43.8, 6.3, 40.6, 37.5],
            ['Norte', 6, 40.0, false, 'Ana', 66.7, 33.4, 33.3, 66.7],
            ['Sur', 4, 49.0, false, 'Ana', 100.0, 100.0, 100.0, 100.0],
        ]);
    });

    it('para reforzar: Centro, donde Beto va adelante por 6,3 puntos', function () {
        $q = escenarioQ();

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];

        expect($r['reforzar'])->toBe([['barrio' => 'Centro', 'detalle' => 'Beto adelante por 6,3 puntos']]);
    });

    it('si la campaña va adelante dentro del margen, es empate técnico', function () {
        $q = escenarioQ();
        $q['consulta']->update(['candidato_propio' => 'Beto']);

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];

        expect($r['reforzar'])->toBe([['barrio' => 'Centro', 'detalle' => 'empate técnico (ventaja dentro del margen)']])
            ->and($r['segunda_blandos']['rivales'])->toBeTrue();
    });

    it('si la campaña empata en el primer lugar con otro que va antes en la lista, es empate técnico', function () {
        $consulta = Consulta::factory()->create(['candidatos' => ['Beto', 'Ana'], 'candidato_propio' => 'Ana']);
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);
        foreach (['Beto', 'Ana'] as $intencion) {
            ConsultaRespuesta::factory()->count(15)->create(['consulta_id' => $consulta->id, 'barrio_id' => $barrio->id, 'intencion' => $intencion]);
        }

        expect(pestanaDe($consulta, adminConsultas(), 'resultados')['resultados']['reforzar'])
            ->toBe([['barrio' => 'Centro', 'detalle' => 'empate técnico (ventaja dentro del margen)']]);
    });

    it('sin candidato de la campaña no hay barrios para reforzar y la segunda opción es de todo el voto blando', function () {
        $q = escenarioQ();
        $q['consulta']->update(['candidato_propio' => null]);

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];

        expect($r['reforzar'])->toBeNull()
            ->and($r['segunda_blandos']['rivales'])->toBeFalse()
            ->and($r['segunda_blandos']['n'])->toBe(19)
            ->and(array_column($r['barrios'], 'propio_pct'))->toBe([null, null, null]);
    });

    it('filtra por fechas (hora de Colombia) y por barrio, y excluye siempre las anuladas', function () {
        $q = escenarioQ();

        $hoy = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['desde' => '2026-10-20'])['resultados'];
        $hasta19 = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['hasta' => '2026-10-19'])['resultados'];
        $sur = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['barrio' => $q['sur']->id])['resultados'];

        expect($hoy['n'])->toBe(10)
            ->and((float) $hoy['margen'])->toBe(31.0)
            ->and(opciones($hoy['intencion']))->toBe([['Ana', 8, 80.0], ['Beto', 2, 20.0], ['Carla', 0, 0.0]])
            ->and($hasta19['n'])->toBe(32)
            ->and($sur['n'])->toBe(4)
            ->and(array_column($sur['barrios'], 'barrio'))->toBe(['Sur']);
    });

    it('trae los barrios para el filtro, incluidos los inactivos, y los filtros aplicados', function () {
        $q = escenarioQ();
        $q['norte']->update(['activo' => false]);

        $props = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['barrio' => $q['norte']->id, 'desde' => '2026-10-01']);

        expect($props['filtros'])->toBe(['barrio' => $q['norte']->id, 'desde' => '2026-10-01', 'hasta' => null])
            ->and(array_column($props['barrios_filtro'], 'nombre'))->toBe(['Centro', 'Norte', 'Sur']);
    });

    it('un filtro inválido es un error de validación', function (array $filtros, string $campo) {
        $q = escenarioQ();

        ingresarComo($q['admin'])->from(route('consultas.show', $q['consulta']))
            ->get(route('consultas.show', ['consulta' => $q['consulta'], 'pestana' => 'resultados', ...$filtros]))
            ->assertSessionHasErrors($campo);
    })->with([
        'fecha mal escrita' => [['desde' => '20-10-2026'], 'desde'],
        'fecha que no existe' => [['hasta' => '2026-02-30'], 'hasta'],
        'barrio que no existe' => [['barrio' => 999999], 'barrio'],
        'hasta antes de desde' => [['desde' => '2026-10-20', 'hasta' => '2026-10-19'], 'hasta'],
    ]);

    it('"Hasta" antes de "Desde" lo dice en palabras', function () {
        $q = escenarioQ();

        ingresarComo($q['admin'])->from(route('consultas.show', $q['consulta']))
            ->get(route('consultas.show', ['consulta' => $q['consulta'], 'pestana' => 'resultados', 'desde' => '2026-10-21', 'hasta' => '2026-10-20']))
            ->assertSessionHasErrors(['hasta' => 'La fecha final no puede ser anterior a la inicial.']);
    });

    it('ver resultados o el mapa audita la consulta con sus filtros (D-8)', function () {
        sanMartin();
        $q = escenarioQ();

        pestanaDe($q['consulta'], $q['admin'], 'resultados');
        pestanaDe($q['consulta'], $q['admin'], 'mapa', ['barrio' => $q['centro']->id, 'desde' => '2026-10-15', 'hasta' => '2026-10-20']);

        expect(detallesDeAuditoria('consulta_resultados_vistos'))->toBe([
            'Sondeo Q (todos los barrios)',
            'Sondeo Q (barrio: Centro, desde 2026-10-15, hasta 2026-10-20)',
        ]);
    });

    it('sin respuestas: n 0, margen vacío y porcentajes en 0', function () {
        $consulta = Consulta::factory()->create(['candidatos' => ['Ana', 'Beto'], 'candidato_propio' => 'Ana']);

        $r = pestanaDe($consulta, adminConsultas(), 'resultados')['resultados'];

        expect($r['n'])->toBe(0)
            ->and($r['margen'])->toBeNull()
            ->and(opciones($r['intencion']))->toBe([['Ana', 0, 0.0], ['Beto', 0, 0.0]])
            ->and($r['segunda'])->toBe([])
            ->and($r['barrios'])->toBe([])
            ->and($r['reforzar'])->toBe([]);
    });

    it('los resultados no se calculan en otras pestañas', function () {
        $q = escenarioQ();

        ingresarComo($q['admin'])->get(route('consultas.show', ['consulta' => $q['consulta'], 'pestana' => 'campo']))
            ->assertInertia(fn (Assert $p) => $p->where('resultados', null)->where('mapa', null));

        expect(detallesDeAuditoria('consulta_resultados_vistos'))->toBe([]);
    });
});

describe('RF-CON-09 Mapa de resultados', function () {
    beforeEach(fn () => sanMartin());

    /** @param  array<string, list<string>>  $porBarrio  barrio de la lista ⇒ intención de cada respuesta */
    function respuestasEn(Consulta $consulta, array $porBarrio): void
    {
        foreach ($porBarrio as $nombre => $intenciones) {
            $barrio = Barrio::query()->firstOrCreate(['nombre' => $nombre, 'municipio_id' => sanMartin()->id]);

            foreach ($intenciones as $i => $intencion) {
                ConsultaRespuesta::factory()->create([
                    'consulta_id' => $consulta->id, 'barrio_id' => $barrio->id, 'intencion' => $intencion,
                    'decision' => $i % 2 === 0 ? 'Puede cambiar' : 'Totalmente decidido',
                ]);
            }
        }
    }

    it('ubica las respuestas en las zonas del plano, con el casco urbano y lo que no está en el plano', function () {
        $consulta = Consulta::factory()->create(['candidatos' => ['Ana', 'Beto', 'No sabe / No responde'], 'candidato_propio' => 'Ana']);
        respuestasEn($consulta, [
            'El Prado' => [...array_fill(0, 20, 'Ana'), ...array_fill(0, 10, 'Beto')],
            'El Caney' => ['Beto', 'Beto'],
            'Vereda Altamira' => ['Beto'],
            'Inventado' => ['Ana'],
        ]);

        $mapa = pestanaDe($consulta, adminConsultas(), 'mapa')['mapa'];

        expect(array_column($mapa['niveles'], 'clave'))->toBe(['barrios', 'veredas'])
            ->and(array_column($mapa['niveles'], 'titulo'))->toBe(['Casco urbano', 'Veredas'])
            ->and($mapa['municipio'])->toBe('San Martín')
            ->and($mapa['candidatos'])->toBe(['Ana', 'Beto', 'No sabe / No responde'])
            ->and(array_map(fn (array $z) => [$z['nombre'], $z['n'], $z['lider'], (float) $z['ventaja']], $mapa['barrios']))->toBe([
                ['El Prado', 30, 'Ana', 33.4],
                ['El Caney', 2, 'Beto', 100.0],
            ])
            ->and(array_map(fn (array $z) => [$z['nombre'], $z['n']], $mapa['veredas']))->toBe([['Altamira', 1]])
            ->and($mapa['casco']['n'])->toBe(32)
            ->and($mapa['casco']['lider'])->toBe('Ana')
            ->and($mapa['no_ubicados'])->toBe(['Inventado']);
    });

    it('sin consultas en veredas no ofrece esa pestaña', function () {
        $consulta = Consulta::factory()->create(['candidatos' => ['Ana', 'Beto']]);
        respuestasEn($consulta, ['El Prado' => ['Ana']]);

        expect(array_column(pestanaDe($consulta, adminConsultas(), 'mapa')['mapa']['niveles'], 'clave'))->toBe(['barrios']);
    });

    it('sin mapa de barrios ni de veredas del municipio llega vacío', function () {
        config(['campana.municipio_predeterminado' => 'Meta/Granada']);
        granada();
        $consulta = Consulta::factory()->create();

        $props = pestanaDe($consulta, adminConsultas(), 'mapa');

        expect($props['mapa'])->toBeNull()
            ->and($props['resultados'])->not->toBeNull();
    });
});

describe('RF-CON-08 Redondeo idéntico al sistema base', function () {
    it('redondea a ÷ b × 1000 a entero: 23 de 80 es 28,8 y 1 de 8 es 12,5', function () {
        expect(ResultadosConsulta::pct(23, 80))->toBe(28.8)
            ->and(ResultadosConsulta::pct(1, 8))->toBe(12.5)
            ->and(ResultadosConsulta::pct(0, 0))->toBe(0.0)
            ->and(ResultadosConsulta::margen(42))->toBe(15.1);
    });
});
