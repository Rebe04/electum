<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Consulta;
use App\Support\AlertasConsulta;
use App\Support\Colacion;
use App\Support\FechaLocal;
use App\Support\PreguntasConsulta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Trabajo de campo de una consulta (RF-CON-06, RF-CON-07): KPIs, avance por barrio y por
 * encuestador frente a la meta, alertas de calidad y respuestas anuladas. Las hechas de un barrio
 * o de un encuestador son las respuestas no anuladas de los pares encuestador–barrio asignados;
 * "recibidas" son todas las no anuladas. No usa los filtros de Resultados ni se audita.
 *
 * @phpstan-type Asignacion array{encuestador_id: int, barrio_id: int, meta: int, barrio: string, encuestador: string, codigo: string, hechas: int, hoy: int}
 * @phpstan-type Respuesta array{id: int, encuestador_id: int, barrio_id: int, segundos: int, firma: string, hora: string, barrio: string, encuestador: string, codigo: string, respuestas: string, motivo_anulacion: string|null}
 */
final class TrabajoDeCampo
{
    /** @return array{kpis: array{recibidas: int, meta: int, avance: int|null, encuestadores_con_alertas: int, anuladas: int}, barrios: list<array{barrio_id: int, nombre: string, meta: int, hechas: int, pct: float}>, encuestadores: list<array<string, mixed>>, alertas: list<array<string, mixed>>, anuladas: list<array<string, mixed>>} */
    public function calcular(Consulta $consulta): array
    {
        $asignaciones = $this->asignaciones($consulta);
        $conteo = DB::table('consulta_respuestas')->where('consulta_id', $consulta->id)
            ->selectRaw('count(*) filter (where not anulada) as recibidas, count(*) filter (where anulada) as anuladas')
            ->first();
        $recibidas = (int) ($conteo->recibidas ?? 0);
        $meta = array_sum(array_column($asignaciones, 'meta'));
        [$alertas, $motivos] = $this->alertas($this->respuestas($consulta, anuladas: false));

        return [
            'kpis' => [
                'recibidas' => $recibidas,
                'meta' => $meta,
                'avance' => $meta > 0 ? (int) round($recibidas / $meta * 100) : null,
                'encuestadores_con_alertas' => count($motivos),
                'anuladas' => (int) ($conteo->anuladas ?? 0),
            ],
            'barrios' => $this->porBarrio($asignaciones),
            'encuestadores' => $this->porEncuestador($asignaciones, $motivos),
            'alertas' => $alertas,
            'anuladas' => array_map(fn (array $r): array => [
                'id' => $r['id'], 'hora' => $r['hora'], 'barrio' => $r['barrio'], 'encuestador' => $r['encuestador'],
                'respuestas' => $r['respuestas'], 'motivo' => $r['motivo_anulacion'],
            ], $this->respuestas($consulta, anuladas: true)),
        ];
    }

    /**
     * Motivos de alerta por id de respuesta, en toda la consulta (RF-CON-07; la hoja Respuestas
     * del Excel los muestra aunque tenga filtros).
     *
     * @return array<int, list<string>>
     */
    public function marcas(Consulta $consulta): array
    {
        return AlertasConsulta::marcar($this->respuestas($consulta, anuladas: false));
    }

    /** a ÷ b × 100 con 1 decimal (0 si b = 0), RF-CON-06 y RF-CON-08. */
    public static function pct(int $a, int $b): float
    {
        return $b > 0 ? round($a / $b * 100, 1) : 0.0;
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
     * @param  list<Asignacion>  $asignaciones
     * @return list<array{barrio_id: int, nombre: string, meta: int, hechas: int, pct: float}>
     */
    private function porBarrio(array $asignaciones): array
    {
        $barrios = [];

        foreach ($asignaciones as $a) {
            $b = $barrios[$a['barrio_id']] ?? ['barrio_id' => $a['barrio_id'], 'nombre' => $a['barrio'], 'meta' => 0, 'hechas' => 0, 'pct' => 0.0];
            $b['meta'] += $a['meta'];
            $b['hechas'] += $a['hechas'];
            $barrios[$a['barrio_id']] = $b;
        }

        return array_values(array_map(fn (array $b): array => [...$b, 'pct' => self::pct($b['hechas'], $b['meta'])], $barrios));
    }

    /**
     * Por código de encuestador.
     *
     * @param  list<Asignacion>  $asignaciones
     * @param  array<int, list<string>>  $motivos
     * @return list<array{id: int, encuestador: string, barrios: string, hoy: int, total: int, meta: int, alertas: list<string>}>
     */
    private function porEncuestador(array $asignaciones, array $motivos): array
    {
        $grupos = [];

        foreach ($asignaciones as $a) {
            $e = $grupos[$a['encuestador_id']] ?? ['codigo' => $a['codigo'], 'encuestador' => $a['encuestador'], 'barrios' => [], 'hoy' => 0, 'total' => 0, 'meta' => 0];
            $e['barrios'][] = $a['barrio'];
            $e['hoy'] += $a['hoy'];
            $e['total'] += $a['hechas'];
            $e['meta'] += $a['meta'];
            $grupos[$a['encuestador_id']] = $e;
        }

        uksort($grupos, fn (int $x, int $y): int => [mb_strtolower($grupos[$x]['codigo']), $x] <=> [mb_strtolower($grupos[$y]['codigo']), $y]);
        $lista = [];

        foreach ($grupos as $id => $e) {
            $lista[] = [
                'id' => $id, 'encuestador' => $e['encuestador'], 'barrios' => implode(', ', $e['barrios']),
                'hoy' => $e['hoy'], 'total' => $e['total'], 'meta' => $e['meta'], 'alertas' => $motivos[$id] ?? [],
            ];
        }

        return $lista;
    }

    /**
     * Las respuestas marcadas, agrupadas por encuestador (por código), y los motivos de cada uno.
     *
     * @param  list<Respuesta>  $validas
     * @return array{list<array{encuestador_id: int, encuestador: string, respuestas: list<array{id: int, hora: string, barrio: string, respuestas: string, motivos: list<string>}>}>, array<int, list<string>>}
     */
    private function alertas(array $validas): array
    {
        $marcas = AlertasConsulta::marcar($validas);
        $grupos = [];
        $motivos = [];

        foreach ($validas as $r) {
            $suyas = $marcas[$r['id']] ?? null;

            if ($suyas === null) {
                continue;
            }

            $g = $grupos[$r['encuestador_id']] ?? ['codigo' => $r['codigo'], 'encuestador' => $r['encuestador'], 'respuestas' => []];
            $g['respuestas'][] = ['id' => $r['id'], 'hora' => $r['hora'], 'barrio' => $r['barrio'], 'respuestas' => $r['respuestas'], 'motivos' => $suyas];
            $grupos[$r['encuestador_id']] = $g;
            $motivos[$r['encuestador_id']] = array_values(array_unique([...($motivos[$r['encuestador_id']] ?? []), ...$suyas]));
        }

        uksort($grupos, fn (int $x, int $y): int => [mb_strtolower($grupos[$x]['codigo']), $x] <=> [mb_strtolower($grupos[$y]['codigo']), $y]);
        $lista = [];

        foreach ($grupos as $id => $g) {
            $lista[] = ['encuestador_id' => $id, 'encuestador' => $g['encuestador'], 'respuestas' => $g['respuestas']];
        }

        return [$lista, $motivos];
    }

    /**
     * Respuestas válidas (por encuestador, hora e id: el orden de las alertas) o anuladas (por hora e id).
     *
     * @return list<Respuesta>
     */
    private function respuestas(Consulta $consulta, bool $anuladas): array
    {
        $zona = FechaLocal::zona();

        return array_values(DB::table('consulta_respuestas as r')
            ->join('barrios as b', 'b.id', '=', 'r.barrio_id')
            ->join('usuarios as u', 'u.id', '=', 'r.encuestador_id')
            ->where('r.consulta_id', $consulta->id)
            ->where('r.anulada', $anuladas)
            ->when(! $anuladas, fn ($q) => $q->orderBy('r.encuestador_id'))
            ->orderBy('r.capturada_en')
            ->orderBy('r.id')
            ->selectRaw('r.id, r.encuestador_id, r.barrio_id, r.motivo_anulacion, r.intencion, r.segunda, r.decision, r.problema, r.edad, r.capturada_en, b.nombre as barrio, u.codigo, u.nombre')
            ->get()
            ->map(function (stdClass $r) use ($zona): array {
                $respuestas = array_map(fn (string $c): string => (string) $r->{$c}, PreguntasConsulta::CAMPOS);
                $hora = CarbonImmutable::parse((string) $r->capturada_en);

                return [
                    'id' => (int) $r->id,
                    'encuestador_id' => (int) $r->encuestador_id,
                    'barrio_id' => (int) $r->barrio_id,
                    'segundos' => $hora->getTimestamp(),
                    'firma' => implode('|', $respuestas),
                    'hora' => $hora->setTimezone($zona)->format('m-d H:i'),
                    'barrio' => (string) $r->barrio,
                    'encuestador' => "{$r->codigo} · {$r->nombre}",
                    'codigo' => (string) $r->codigo,
                    'respuestas' => implode(' · ', $respuestas),
                    'motivo_anulacion' => $r->motivo_anulacion === null ? null : (string) $r->motivo_anulacion,
                ];
            })
            ->all());
    }
}
