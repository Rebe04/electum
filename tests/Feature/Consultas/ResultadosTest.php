<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use App\Queries\ResultadosConsulta;
use Database\Factories\ConsultaFactory;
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

/**
 * Las opciones de una pregunta en los resultados.
 *
 * @param  array<string, mixed>  $r
 * @return list<array{string, int, float}>
 */
function deLaPregunta(array $r, string $texto): array
{
    $pregunta = array_values(array_filter($r['preguntas'], fn (array $p): bool => $p['texto'] === $texto))[0];

    return opciones($pregunta['opciones']);
}

/** Cambia la opción de la campaña sin tocar las respuestas. */
function campanaEs(Consulta $consulta, ?string $opcion): void
{
    $principal = $consulta->preguntas()->where('principal', true)->firstOrFail();
    $principal->opciones()->getQuery()->toBase()->update(['de_la_campana' => false]);

    if ($opcion !== null) {
        $principal->opciones()->where('texto', $opcion)->update(['de_la_campana' => true]);
    }
}

describe('RF-CON-08 Resultados (escenario Q)', function () {
    it('cuenta 42 válidas con margen de 15,1 y la distribución de cada pregunta, en orden', function () {
        $q = escenarioQ();

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];

        expect($r['n'])->toBe(42)
            ->and((float) $r['margen'])->toBe(15.1)
            ->and($r['confianza'])->toBe(95)
            ->and(array_column($r['preguntas'], 'texto'))->toBe(['Intención', 'Segunda', 'Decisión', 'Problema', 'Edad'])
            ->and(array_column($r['preguntas'], 'principal'))->toBe([true, false, false, false, false])
            ->and(deLaPregunta($r, 'Intención'))->toBe([['Ana', 20, 47.6], ['Beto', 16, 38.1], ['Carla', 6, 14.3]])
            ->and(deLaPregunta($r, 'Segunda'))->toBe([['Ana', 16, 38.1], ['Beto', 14, 33.3], ['Carla', 6, 14.3], ['Ninguna', 6, 14.3]])
            ->and(deLaPregunta($r, 'Decisión'))->toBe([['Totalmente decidido', 23, 54.8], ['Puede cambiar', 15, 35.7], ['No ha decidido', 4, 9.5]])
            ->and(deLaPregunta($r, 'Problema'))->toBe([['Empleo', 21, 50.0], ['Vías', 14, 33.3], ['Salud', 7, 16.7]])
            ->and(deLaPregunta($r, 'Edad'))->toBe([['18–29', 14, 33.3], ['30–44', 10, 23.8], ['45–59', 9, 21.4], ['60 o más', 9, 21.4]]);
    });

    it('el cruce reparte la pregunta elegida dentro de cada opción de la principal: da el voto blando', function () {
        $q = escenarioQ();
        $decision = $q['consulta']->preguntas()->where('texto', 'Decisión')->value('id');

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['cruce' => $decision])['resultados'];

        expect($r['cruce']['pregunta_id'])->toBe($decision)
            ->and($r['cruce']['pregunta'])->toBe('Decisión')
            ->and(array_map(fn (array $f) => [$f['opcion'], $f['n'], opciones($f['reparto'])], $r['cruce']['filas']))->toBe([
                ['Ana', 20, [['Totalmente decidido', 13, 65.0], ['Puede cambiar', 7, 35.0], ['No ha decidido', 0, 0.0]]],
                ['Beto', 16, [['Totalmente decidido', 8, 50.0], ['Puede cambiar', 6, 37.5], ['No ha decidido', 2, 12.5]]],
                ['Carla', 6, [['Totalmente decidido', 2, 33.3], ['Puede cambiar', 2, 33.3], ['No ha decidido', 2, 33.3]]],
            ]);
    });

    it('sin elegir, el cruce usa la primera pregunta que no es la principal; una que no es de la consulta no vale', function () {
        $q = escenarioQ();

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];
        $ajena = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['cruce' => 999999])['resultados'];

        expect($r['cruce']['pregunta'])->toBe('Segunda')
            ->and(array_column($r['preguntas_cruce'], 'texto'))->toBe(['Segunda', 'Decisión', 'Problema', 'Edad'])
            ->and($ajena['cruce']['pregunta'])->toBe('Segunda');
    });

    it('por barrio: quién va adelante solo con 30 o más, ventaja, margen y la opción de la campaña', function () {
        $q = escenarioQ();

        $barrios = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados']['barrios'];

        expect(array_map(fn (array $b) => [$b['barrio'], $b['n'], (float) $b['margen'], $b['suficiente'], $b['lider'], (float) $b['pct_lider'], (float) $b['ventaja'], (float) $b['propio_pct']], $barrios))->toBe([
            ['Centro', 32, 17.3, true, 'Beto', 43.8, 6.3, 37.5],
            ['Norte', 6, 40.0, false, 'Ana', 66.7, 33.4, 66.7],
            ['Sur', 4, 49.0, false, 'Ana', 100.0, 100.0, 100.0],
        ]);
    });

    it('para reforzar: Centro, donde Beto va adelante por 6,3 puntos', function () {
        $q = escenarioQ();

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];

        expect($r['opcion_campana'])->toBe('Ana')
            ->and($r['reforzar'])->toBe([['barrio' => 'Centro', 'detalle' => 'Beto adelante por 6,3 puntos']]);
    });

    it('si la campaña va adelante dentro del margen, es empate técnico', function () {
        $q = escenarioQ();
        campanaEs($q['consulta'], 'Beto');

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];

        expect($r['reforzar'])->toBe([['barrio' => 'Centro', 'detalle' => 'empate técnico (ventaja dentro del margen)']]);
    });

    it('si la campaña empata en el primer lugar con otra que va antes en la lista, es empate técnico', function () {
        $consulta = consultaConPreguntas(['Voto' => ['Beto', 'Ana']], 'Voto', 'Ana');
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);
        foreach (['Beto', 'Ana'] as $voto) {
            ConsultaRespuesta::factory()->count(15)->responde(['Voto' => $voto])->create(['consulta_id' => $consulta->id, 'barrio_id' => $barrio->id]);
        }

        expect(pestanaDe($consulta, adminConsultas(), 'resultados')['resultados']['reforzar'])
            ->toBe([['barrio' => 'Centro', 'detalle' => 'empate técnico (ventaja dentro del margen)']]);
    });

    it('sin opción de la campaña no hay barrios para reforzar', function () {
        $q = escenarioQ();
        campanaEs($q['consulta'], null);

        $r = pestanaDe($q['consulta'], $q['admin'], 'resultados')['resultados'];

        expect($r['reforzar'])->toBeNull()
            ->and($r['opcion_campana'])->toBeNull()
            ->and(array_column($r['barrios'], 'propio_pct'))->toBe([null, null, null]);
    });

    it('sin pregunta principal: solo porcentajes por pregunta y, por barrio, cantidad y margen', function () {
        $consulta = consultaConPreguntas(['A' => ['Sí', 'No'], 'B' => ['Uno', 'Dos']]);
        $consulta->preguntas()->getQuery()->toBase()->update(['principal' => false]);
        ConsultaRespuesta::factory()->count(3)->responde(['A' => 'No', 'B' => 'Dos'])->create(['consulta_id' => $consulta->id, 'barrio_id' => Barrio::factory()->create(['nombre' => 'Centro'])->id]);

        $r = pestanaDe($consulta, adminConsultas(), 'resultados')['resultados'];

        expect($r['pregunta_principal'])->toBeNull()
            ->and($r['cruce'])->toBeNull()
            ->and($r['reforzar'])->toBeNull()
            ->and(deLaPregunta($r, 'A'))->toBe([['No', 3, 100.0], ['Sí', 0, 0.0]])
            ->and($r['barrios'][0]['n'])->toBe(3)
            ->and($r['barrios'][0]['lider'])->toBeNull();
    });

    it('con una sola pregunta no hay cruce', function () {
        $consulta = consultaConPreguntas(['A' => ['Sí', 'No']], 'A');

        $r = pestanaDe($consulta, adminConsultas(), 'resultados')['resultados'];

        expect($r['cruce'])->toBeNull()->and($r['preguntas_cruce'])->toBe([]);
    });

    it('filtra por fechas (hora de Colombia) y por barrio, y excluye siempre las anuladas', function () {
        $q = escenarioQ();

        $hoy = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['desde' => '2026-10-20'])['resultados'];
        $hasta19 = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['hasta' => '2026-10-19'])['resultados'];
        $sur = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['barrio' => $q['sur']->id])['resultados'];

        expect($hoy['n'])->toBe(10)
            ->and((float) $hoy['margen'])->toBe(31.0)
            ->and(deLaPregunta($hoy, 'Intención'))->toBe([['Ana', 8, 80.0], ['Beto', 2, 20.0], ['Carla', 0, 0.0]])
            ->and($hasta19['n'])->toBe(32)
            ->and($sur['n'])->toBe(4)
            ->and(array_column($sur['barrios'], 'barrio'))->toBe(['Sur'])
            ->and($sur['cruce']['filas'][0]['n'])->toBe(4);
    });

    it('trae los barrios para el filtro, incluidos los inactivos, y los filtros aplicados', function () {
        $q = escenarioQ();
        $q['norte']->update(['activo' => false]);

        $props = pestanaDe($q['consulta'], $q['admin'], 'resultados', ['barrio' => $q['norte']->id, 'desde' => '2026-10-01']);

        expect($props['filtros'])->toBe(['barrio' => $q['norte']->id, 'desde' => '2026-10-01', 'hasta' => null, 'cruce' => null])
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

    it('ver resultados o el mapa audita la consulta con sus filtros y el cruce elegido (D-8)', function () {
        sanMartin();
        $q = escenarioQ();

        pestanaDe($q['consulta'], $q['admin'], 'resultados');
        pestanaDe($q['consulta'], $q['admin'], 'mapa', ['barrio' => $q['centro']->id, 'desde' => '2026-10-15', 'hasta' => '2026-10-20']);
        pestanaDe($q['consulta'], $q['admin'], 'resultados', ['cruce' => $q['consulta']->preguntas()->where('texto', 'Edad')->value('id')]);

        expect(detallesDeAuditoria('consulta_resultados_vistos'))->toBe([
            'Sondeo Q (todos los barrios)',
            'Sondeo Q (barrio: Centro, desde 2026-10-15, hasta 2026-10-20)',
            'Sondeo Q (todos los barrios, cruce: Edad)',
        ]);
    });

    it('sin respuestas: n 0, margen vacío y porcentajes en 0', function () {
        $consulta = consultaConPreguntas(['Voto' => ['Ana', 'Beto'], 'Otra' => ['Sí', 'No']], 'Voto', 'Ana');

        $r = pestanaDe($consulta, adminConsultas(), 'resultados')['resultados'];

        expect($r['n'])->toBe(0)
            ->and($r['margen'])->toBeNull()
            ->and(deLaPregunta($r, 'Voto'))->toBe([['Ana', 0, 0.0], ['Beto', 0, 0.0]])
            ->and($r['cruce']['filas'])->toBe([])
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

    /** @param  array<string, list<string>>  $porBarrio  barrio de la lista ⇒ voto de cada respuesta */
    function respuestasEn(Consulta $consulta, array $porBarrio): void
    {
        foreach ($porBarrio as $nombre => $votos) {
            $barrio = Barrio::query()->firstOrCreate(['nombre' => $nombre, 'municipio_id' => sanMartin()->id]);

            foreach ($votos as $voto) {
                ConsultaRespuesta::factory()->responde(['Voto' => $voto])->create(['consulta_id' => $consulta->id, 'barrio_id' => $barrio->id]);
            }
        }
    }

    it('ubica las respuestas en las zonas del plano, con el casco urbano y lo que no está en el plano', function () {
        $consulta = consultaConPreguntas(['Voto' => ['Ana', 'Beto', 'No sabe / No responde']], 'Voto', 'Ana');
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
        $consulta = consultaConPreguntas(['Voto' => ['Ana', 'Beto']]);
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

    it('sin pregunta principal no hay mapa', function () {
        $consulta = Consulta::factory()->create();
        ConsultaFactory::preguntasDe($consulta, ['A' => ['Sí', 'No']], 'ninguna');

        $props = pestanaDe($consulta, adminConsultas(), 'mapa');

        expect($props['mapa'])->toBeNull()
            ->and($props['resultados']['pregunta_principal'])->toBeNull();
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
