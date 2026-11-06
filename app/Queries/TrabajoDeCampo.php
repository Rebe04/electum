<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Consulta;
use App\Models\ConsultaRevision;
use App\Support\AlertasConsulta;
use App\Support\Colacion;
use App\Support\FechaLocal;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Trabajo de campo de una consulta (RF-CON-06, RF-CON-07, RF-CON-13): KPIs, avance por barrio y por
 * encuestador frente a la meta, alertas de calidad, respuestas anuladas y por revisar. Las hechas de un barrio
 * o de un encuestador son las respuestas no anuladas de los pares encuestador–barrio asignados;
 * "recibidas" son todas las no anuladas. No usa los filtros de Resultados ni se audita: por eso no
 * muestra ninguna respuesta suelta (RN-19, decisiones del 2026-10-20 y del 2026-11-06).
 *
 * Rendimiento: las alertas recorren las respuestas en streaming con solo las columnas que usan; los
 * detalles se piden solo de las marcadas, hasta 200 por encuestador, y las anuladas, las 200 más
 * recientes (la página no crece sin límite).
 *
 * @phpstan-type Asignacion array{encuestador_id: int, barrio_id: int, meta: int, barrio: string, encuestador: string, codigo: string, hechas: int, hoy: int}
 * @phpstan-type Alertas array{marcas: array<int, list<string>>, por_encuestador: array<int, array{resumen: list<string>, ids: list<int>}>}
 */
final class TrabajoDeCampo
{
    /** Filas de alertas por encuestador y de anuladas que llegan a la pantalla. */
    public const int LIMITE_FILAS = 200;

    /** @return array{kpis: array{recibidas: int, meta: int, avance: int|null, encuestadores_con_alertas: int, anuladas: int, por_revisar: int}, barrios: list<array{barrio_id: int, nombre: string, meta: int, hechas: int, pct: float}>, encuestadores: list<array{id: int, encuestador: string, barrios: string, hoy: int, total: int, meta: int, alertas: list<string>}>, alertas: list<array<string, mixed>>, anuladas: list<array<string, mixed>>, por_revisar: list<array{id: int, hora: string, barrio: string, encuestador: string, motivo: string}>} */
    public function calcular(Consulta $consulta): array
    {
        $conteo = DB::table('consulta_respuestas')->where('consulta_id', $consulta->id)
            ->selectRaw('count(*) filter (where not anulada) as recibidas, count(*) filter (where anulada) as anuladas')
            ->first();
        $recibidas = (int) ($conteo->recibidas ?? 0);
        $alertas = $this->alertas($consulta);
        ['barrios' => $barrios, 'encuestadores' => $encuestadores] = $this->avance($consulta, $alertas);
        $meta = array_sum(array_column($barrios, 'meta'));

        return [
            'kpis' => [
                'recibidas' => $recibidas,
                'meta' => $meta,
                'avance' => $meta > 0 ? (int) round($recibidas / $meta * 100) : null,
                'encuestadores_con_alertas' => count($alertas['por_encuestador']),
                'anuladas' => (int) ($conteo->anuladas ?? 0),
                'por_revisar' => ConsultaRevision::query()->where('consulta_id', $consulta->id)->porRevisar()->count(),
            ],
            'barrios' => $barrios,
            'encuestadores' => $encuestadores,
            'alertas' => $this->filasDeAlertas($alertas),
            'anuladas' => $this->anuladas($consulta),
            'por_revisar' => $this->porRevisar($consulta),
        ];
    }

    /**
     * Alertas de calidad de toda la consulta (RF-CON-07), sin filtros.
     *
     * @return Alertas
     */
    public function alertas(Consulta $consulta): array
    {
        return AlertasConsulta::calcular($this->paraAlertas($consulta));
    }

    /**
     * Avance por barrio (por nombre) y por encuestador (por código) frente a la meta, con el
     * resumen de las alertas de cada encuestador.
     *
     * @param  Alertas  $alertas
     * @return array{barrios: list<array{barrio_id: int, nombre: string, meta: int, hechas: int, pct: float}>, encuestadores: list<array{id: int, encuestador: string, barrios: string, hoy: int, total: int, meta: int, alertas: list<string>}>}
     */
    public function avance(Consulta $consulta, array $alertas): array
    {
        $asignaciones = $this->asignaciones($consulta);
        $barrios = [];
        $grupos = [];

        foreach ($asignaciones as $a) {
            $barrios[$a['barrio_id']] ??= ['barrio_id' => $a['barrio_id'], 'nombre' => $a['barrio'], 'meta' => 0, 'hechas' => 0, 'pct' => 0.0];
            $barrios[$a['barrio_id']]['meta'] += $a['meta'];
            $barrios[$a['barrio_id']]['hechas'] += $a['hechas'];

            $grupos[$a['encuestador_id']] ??= ['codigo' => $a['codigo'], 'encuestador' => $a['encuestador'], 'barrios' => [], 'hoy' => 0, 'total' => 0, 'meta' => 0];
            $grupos[$a['encuestador_id']]['barrios'][] = $a['barrio'];
            $grupos[$a['encuestador_id']]['hoy'] += $a['hoy'];
            $grupos[$a['encuestador_id']]['total'] += $a['hechas'];
            $grupos[$a['encuestador_id']]['meta'] += $a['meta'];
        }

        uksort($grupos, fn (int $x, int $y): int => [mb_strtolower($grupos[$x]['codigo']), $x] <=> [mb_strtolower($grupos[$y]['codigo']), $y]);
        $encuestadores = [];

        foreach ($grupos as $id => $e) {
            $encuestadores[] = [
                'id' => $id, 'encuestador' => $e['encuestador'], 'barrios' => implode(', ', $e['barrios']),
                'hoy' => $e['hoy'], 'total' => $e['total'], 'meta' => $e['meta'],
                'alertas' => $alertas['por_encuestador'][$id]['resumen'] ?? [],
            ];
        }

        return [
            'barrios' => array_values(array_map(fn (array $b): array => [...$b, 'pct' => self::pct($b['hechas'], $b['meta'])], $barrios)),
            'encuestadores' => $encuestadores,
        ];
    }

    /** a ÷ b × 100 con 1 decimal (0 si b = 0), RF-CON-06 y RF-CON-08: el mismo redondeo de Resultados. */
    public static function pct(int $a, int $b): float
    {
        return ResultadosConsulta::pct($a, $b);
    }

    /**
     * Cada asignación con sus hechas y las de hoy (fecha local, RN-10), por nombre de barrio.
     *
     * @return list<Asignacion>
     */
    private function asignaciones(Consulta $consulta): array
    {
        $hoy = CarbonImmutable::parse(FechaLocal::hoy(), FechaLocal::zona());
        $hechas = DB::table('consulta_respuestas')
            ->where('consulta_id', $consulta->id)
            ->where('anulada', false)
            ->groupBy('encuestador_id', 'barrio_id')
            ->select('encuestador_id', 'barrio_id')
            ->selectRaw('count(*) as hechas')
            ->selectRaw('count(*) filter (where capturada_en >= ? and capturada_en < ?) as hoy', [$hoy->utc(), $hoy->addDay()->utc()]);

        return array_values(DB::table('consulta_asignaciones as a')
            ->join('barrios as b', 'b.id', '=', 'a.barrio_id')
            ->join('usuarios as u', 'u.id', '=', 'a.encuestador_id')
            ->leftJoinSub($hechas, 'r', fn (JoinClause $j) => $j->on('r.encuestador_id', '=', 'a.encuestador_id')->on('r.barrio_id', '=', 'a.barrio_id'))
            ->where('a.consulta_id', $consulta->id)
            ->orderByRaw(Colacion::sinMayusculas('b.nombre'))
            ->orderBy('b.id')
            ->selectRaw('a.encuestador_id, a.barrio_id, a.meta, b.nombre as barrio, u.codigo, u.nombre, coalesce(r.hechas, 0) as hechas, coalesce(r.hoy, 0) as hoy')
            ->get()
            ->map(fn (stdClass $a): array => [
                'encuestador_id' => (int) $a->encuestador_id,
                'barrio_id' => (int) $a->barrio_id,
                'meta' => (int) $a->meta,
                'barrio' => (string) $a->barrio,
                'encuestador' => "{$a->codigo} · {$a->nombre}",
                'codigo' => (string) $a->codigo,
                'hechas' => (int) $a->hechas,
                'hoy' => (int) $a->hoy,
            ])
            ->all());
    }

    /**
     * Las no anuladas con solo lo que usan las alertas, en streaming, por encuestador, hora e id.
     *
     * @return Generator<int, array{id: int, encuestador_id: int, barrio_id: int, segundos: int, firma: string}>
     */
    private function paraAlertas(Consulta $consulta): Generator
    {
        $cursor = DB::table('consulta_respuestas')
            ->where('consulta_id', $consulta->id)
            ->where('anulada', false)
            ->orderBy('encuestador_id')->orderBy('capturada_en')->orderBy('id')
            ->selectRaw('id, encuestador_id, barrio_id, extract(epoch from capturada_en)::bigint as segundos, firma')
            ->cursor();

        /** @var stdClass $r */
        foreach ($cursor as $r) {
            yield [
                'id' => (int) $r->id,
                'encuestador_id' => (int) $r->encuestador_id,
                'barrio_id' => (int) $r->barrio_id,
                'segundos' => (int) $r->segundos,
                'firma' => (string) $r->firma,
            ];
        }
    }

    /**
     * Las marcadas agrupadas por encuestador (por código), hasta 200 por encuestador en orden de hora.
     *
     * @param  Alertas  $alertas
     * @return list<array{encuestador_id: int, encuestador: string, total: int, respuestas: list<array{id: int, hora: string, barrio: string, motivos: list<string>}>}>
     */
    private function filasDeAlertas(array $alertas): array
    {
        $ids = [];

        foreach ($alertas['por_encuestador'] as $e) {
            array_push($ids, ...array_slice($e['ids'], 0, self::LIMITE_FILAS));
        }

        if ($ids === []) {
            return [];
        }

        $grupos = [];

        foreach ($this->detalles(fn ($q) => $q->whereIn('r.id', $ids)->orderBy('r.encuestador_id')->orderBy('r.capturada_en')->orderBy('r.id')) as $r) {
            $grupos[$r['encuestador_id']] ??= [
                'encuestador_id' => $r['encuestador_id'], 'encuestador' => $r['encuestador'], 'codigo' => $r['codigo'],
                'total' => count($alertas['por_encuestador'][$r['encuestador_id']]['ids'] ?? []), 'respuestas' => [],
            ];
            $grupos[$r['encuestador_id']]['respuestas'][] = [
                'id' => $r['id'], 'hora' => $r['hora'], 'barrio' => $r['barrio'],
                'motivos' => $alertas['marcas'][$r['id']] ?? [],
            ];
        }

        uasort($grupos, fn (array $x, array $y): int => [mb_strtolower($x['codigo']), $x['encuestador_id']] <=> [mb_strtolower($y['codigo']), $y['encuestador_id']]);

        return array_values(array_map(function (array $g): array {
            unset($g['codigo']);

            return $g;
        }, $grupos));
    }

    /**
     * Las 200 anuladas más recientes (el total va en los KPIs).
     *
     * @return list<array{id: int, hora: string, barrio: string, encuestador: string, motivo: string|null}>
     */
    private function anuladas(Consulta $consulta): array
    {
        return array_map(fn (array $r): array => [
            'id' => $r['id'], 'hora' => $r['hora'], 'barrio' => $r['barrio'], 'encuestador' => $r['encuestador'],
            'motivo' => $r['motivo_anulacion'],
        ], $this->detalles(fn ($q) => $q->where('r.consulta_id', $consulta->id)->where('r.anulada', true)
            ->orderByDesc('r.capturada_en')->orderByDesc('r.id')->limit(self::LIMITE_FILAS)));
    }

    /**
     * Las 200 por revisar más antiguas (RF-CON-13), sin las respuestas (RN-19; el total va en los KPIs).
     *
     * @return list<array{id: int, hora: string, barrio: string, encuestador: string, motivo: string}>
     */
    private function porRevisar(Consulta $consulta): array
    {
        $zona = FechaLocal::zona();

        return array_values(ConsultaRevision::query()->where('consulta_id', $consulta->id)->porRevisar()
            ->with(['barrio:id,nombre', 'encuestador:id,codigo,nombre'])
            ->orderBy('capturada_en')->orderBy('id')->limit(self::LIMITE_FILAS)->get()
            ->map(fn (ConsultaRevision $r): array => [
                'id' => $r->id,
                'hora' => $r->capturada_en->setTimezone($zona)->format('m-d H:i'),
                'barrio' => $r->barrio->nombre ?? '—',
                'encuestador' => "{$r->encuestador->codigo} · {$r->encuestador->nombre}",
                'motivo' => $r->motivo,
            ])->all());
    }

    /**
     * Respuestas con barrio, encuestador y hora local.
     *
     * @param  callable(Builder): mixed  $acotar
     * @return list<array{id: int, encuestador_id: int, hora: string, barrio: string, encuestador: string, codigo: string, motivo_anulacion: string|null}>
     */
    private function detalles(callable $acotar): array
    {
        $zona = FechaLocal::zona();
        $consulta = DB::table('consulta_respuestas as r')
            ->join('barrios as b', 'b.id', '=', 'r.barrio_id')
            ->join('usuarios as u', 'u.id', '=', 'r.encuestador_id')
            ->selectRaw('r.id, r.encuestador_id, r.motivo_anulacion, r.capturada_en, b.nombre as barrio, u.codigo, u.nombre');
        $acotar($consulta);

        return array_values($consulta->get()->map(fn (stdClass $r): array => [
            'id' => (int) $r->id,
            'encuestador_id' => (int) $r->encuestador_id,
            'hora' => CarbonImmutable::parse((string) $r->capturada_en)->setTimezone($zona)->format('m-d H:i'),
            'barrio' => (string) $r->barrio,
            'encuestador' => "{$r->codigo} · {$r->nombre}",
            'codigo' => (string) $r->codigo,
            'motivo_anulacion' => $r->motivo_anulacion === null ? null : (string) $r->motivo_anulacion,
        ])->all());
    }
}
