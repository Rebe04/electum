<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cierre de F19/F14: una consulta con 50.000 respuestas (20 encuestadores, 50 barrios). Excluida de
 * la corrida normal: `php artisan test --group=rendimiento`.
 *
 * @return array{consulta: Consulta, encuestador: Usuario, barrio: Barrio}
 */
function consultaConVolumen(): array
{
    $consulta = consultaConPreguntas([
        'Intención' => ['Ana', 'Beto', 'Carla', 'En blanco'],
        'Segunda' => ['Ana', 'Beto', 'Ninguna'],
        'Decisión' => ['Totalmente decidido', 'Puede cambiar', 'No ha decidido'],
        'Problema' => ['Empleo', 'Vías', 'Salud'],
        'Edad' => ['18–29', '30–44', '45–59', '60 o más'],
    ], 'Intención', 'Ana');
    $encuestadores = Usuario::factory()->count(20)->encuestador()->create();
    $barrios = Barrio::factory()->count(50)->create();

    foreach ($encuestadores as $i => $e) {
        foreach ($barrios->slice(($i * 5) % 50, 5) as $b) {
            ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id, 'encuestador_id' => $e->id, 'barrio_id' => $b->id, 'meta' => 500]);
        }
    }

    $e = $encuestadores->modelKeys();
    $b = $barrios->modelKeys();
    DB::statement("insert into consulta_respuestas (consulta_id, encuestador_id, barrio_id, firma, cliente_id, capturada_en, recibida_en, anulada, motivo_anulacion)
        select ?, (?::bigint[])[1 + g % 20], (?::bigint[])[1 + (g * 7) % 50],
            md5((g % 12)::text), 'v' || g, now() - (g * 37 || ' seconds')::interval, now(),
            g % 50 = 0, case when g % 50 = 0 then 'x' end
        from generate_series(1, 50000) g", [$consulta->id, '{'.implode(',', $e).'}', '{'.implode(',', $b).'}']);

    // Cada respuesta toca una opción de cada pregunta, como en campo.
    foreach ($consulta->preguntas()->with('opciones')->get() as $pregunta) {
        DB::statement('insert into consulta_respuesta_valores (respuesta_id, pregunta_id, opcion_id)
            select r.id, ?, (?::bigint[])[1 + r.id % ?] from consulta_respuestas r where r.consulta_id = ?', [
            $pregunta->id, '{'.$pregunta->opciones->pluck('id')->implode(',').'}', $pregunta->opciones->count(), $consulta->id,
        ]);
    }

    DB::statement('analyze consulta_respuestas');
    DB::statement('analyze consulta_respuesta_valores');

    return ['consulta' => $consulta, 'encuestador' => $encuestadores->first(), 'barrio' => $barrios->first()];
}

describe('RF-CON Rendimiento de las consultas', function () {
    it('cada pestaña con 50.000 respuestas responde rápido y el envío del celular también', function () {
        sanMartin();
        ['consulta' => $consulta] = consultaConVolumen();
        $admin = adminConsultas();
        $medir = function (callable $peticion): float {
            $peticion(); // calienta caché y planes
            $inicio = hrtime(true);
            $peticion();

            return (hrtime(true) - $inicio) / 1e6;
        };
        $tiempos = [];

        foreach (['campo', 'resultados', 'mapa', 'metas'] as $pestana) {
            $tiempos[$pestana] = $medir(fn () => ingresarComo($admin)->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => $pestana]))->assertOk());
        }

        $tiempos['lista'] = $medir(fn () => ingresarComo($admin)->get(route('consultas.index'))->assertOk());
        $asignacion = ConsultaAsignacion::query()->where('consulta_id', $consulta->id)->firstOrFail();
        $tiempos['respuesta'] = $medir(fn () => ingresarComo($asignacion->encuestador)->postJson(route('respuestas.store'), [
            'cliente_id' => (string) Str::uuid(), 'consulta_id' => $consulta->id, 'barrio_id' => $asignacion->barrio_id,
            'respuestas' => $consulta->preguntas()->with('opciones')->get()->mapWithKeys(fn ($p) => [$p->id => (string) $p->opciones->first()?->id])->all(),
        ])->assertCreated());
        $tiempos['mis barrios'] = $medir(fn () => ingresarComo($asignacion->encuestador)->getJson(route('barrios.mios.datos'))->assertOk());

        fwrite(STDERR, PHP_EOL.collect($tiempos)->map(fn (float $ms, string $caso) => sprintf('  %-12s %7.1f ms', $caso, $ms))->implode(PHP_EOL).PHP_EOL);

        expect($tiempos['respuesta'])->toBeLessThan(150)
            ->and($tiempos['mis barrios'])->toBeLessThan(150)
            ->and(collect($tiempos)->filter(fn (float $ms) => $ms >= 1500)->all())->toBe([]);
    })->group('rendimiento');

    it('exporta las 50.000 respuestas en streaming, con poca memoria', function () {
        ['consulta' => $consulta] = consultaConVolumen();

        $memoria = memory_get_usage(true);
        $inicio = hrtime(true);
        $libro = ingresarComo(adminConsultas())->get(route('consultas.exportar', $consulta))->assertOk()->streamedContent();
        $segundos = (hrtime(true) - $inicio) / 1e9;
        $megas = (memory_get_peak_usage(true) - $memoria) / 1048576;

        fwrite(STDERR, sprintf(PHP_EOL.'  exportación de la consulta: %.1f s, %.1f MB de memoria, archivo de %.1f MB'.PHP_EOL, $segundos, $megas, strlen($libro) / 1048576));

        expect($segundos)->toBeLessThan(30)->and($megas)->toBeLessThan(128);
    })->group('rendimiento');
});
