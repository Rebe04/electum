<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Consulta;
use App\Models\ConsultaOpcion;
use App\Models\ConsultaPregunta;
use App\Support\Colacion;
use App\Support\FechaLocal;
use App\Support\FiltrosConsulta;
use App\Support\Mapas\Ubicador;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Resultados de una consulta (RF-CON-08) y sus totales por zona del plano (RF-CON-09). Siempre sin
 * las anuladas y con los filtros. Las respuestas llegan agrupadas por barrio, pregunta y opción (con
 * su cantidad): pocas filas aunque haya miles de respuestas.
 *
 * Fórmulas: porcentaje = a ÷ b × 100 con 1 decimal (0 si b = 0); margen de error (95 %) =
 * 1,96 × √(0,25 ÷ n) × 100 con 1 decimal (vacío si n = 0).
 *
 * @phpstan-type Lectura array{barrios: array<int, array{barrio: string, n: int}>, valores: list<array{barrio_id: int, pregunta_id: int, opcion_id: int, n: int}>}
 * @phpstan-type Conteo array{opcion: string, n: int, pct: float}
 * @phpstan-type Resumen array{n: int, margen: float|null, suficiente: bool, lider: string|null, pct_lider: float, segundo: string|null, pct_segundo: float, ventaja: float, propio_pct: float|null}
 */
final class ResultadosConsulta
{
    /** Consultas mínimas en un barrio para decir quién va adelante. */
    public const int MINIMO_BARRIO = 30;

    /**
     * @param  Lectura|null  $lectura  la ya leída con estos filtros (la pestaña Mapa la comparte)
     * @param  int|null  $cruce  la pregunta que se cruza con la principal; sin ella, la primera
     * @return array<string, mixed>
     */
    public function calcular(Consulta $consulta, FiltrosConsulta $filtros, ?array $lectura = null, ?int $cruce = null): array
    {
        $consulta->loadMissing('preguntas.opciones');
        $lectura ??= $this->leer($consulta, $filtros);
        $n = array_sum(array_column($lectura['barrios'], 'n'));
        $principal = $consulta->preguntaPrincipal();
        $propio = $consulta->opcionCampana()?->texto;
        $barrios = $this->porBarrio($consulta, $lectura);

        return [
            'n' => $n,
            'margen' => self::margen($n),
            'confianza' => 95,
            'preguntas' => array_values($consulta->preguntas->map(fn (ConsultaPregunta $p): array => [
                'id' => $p->id,
                'texto' => $p->texto,
                'principal' => $p->principal,
                'opciones' => self::conteo(self::cuentasDe($lectura['valores'], $p->id), $p, $n),
            ])->all()),
            'pregunta_principal' => $principal?->texto,
            'opcion_campana' => $propio,
            'preguntas_cruce' => array_values($consulta->preguntas->reject(fn (ConsultaPregunta $p): bool => $p->principal)
                ->map(fn (ConsultaPregunta $p): array => ['id' => $p->id, 'texto' => $p->texto])->all()),
            'cruce' => $principal === null ? null : $this->cruce($consulta, $filtros, $principal, $cruce),
            'barrios' => $barrios,
            'reforzar' => $propio === null ? null : $this->reforzar($barrios, $propio),
        ];
    }

    /**
     * Totales por zona del plano del municipio (RF-CON-09): barrios, veredas, el casco urbano
     * (todos los barrios juntos) y los barrios de la lista que no están en el plano.
     *
     * @param  Lectura|null  $lectura  la ya leída con estos filtros
     * @return array{barrios: list<array<string, mixed>>, veredas: list<array<string, mixed>>, casco: array<string, mixed>, no_ubicados: list<string>}
     */
    public function porZona(Consulta $consulta, FiltrosConsulta $filtros, Ubicador $ubicador, ?array $lectura = null): array
    {
        $consulta->loadMissing('preguntas.opciones');
        $lectura ??= $this->leer($consulta, $filtros);
        $grupos = ['barrios' => [], 'veredas' => []];
        $noUbicados = [];

        foreach ($lectura['barrios'] as $id => $b) {
            $lugar = $ubicador->ubicar($b['barrio']);

            if ($lugar === null) {
                $noUbicados[$b['barrio']] = $b['n'];

                continue;
            }

            $grupos[$lugar['nivel']][$lugar['zona']][] = $id;
        }

        arsort($noUbicados);
        /** @param  array<string, list<int>>  $porZona */
        $zonas = function (array $porZona) use ($consulta, $lectura): array {
            $lista = [];

            foreach ($porZona as $zona => $barrios) {
                $lista[] = ['nombre' => (string) $zona, ...$this->resumenDe($consulta, $lectura, $barrios)];
            }

            return $lista;
        };

        return [
            'barrios' => self::porN($zonas($grupos['barrios'])),
            'veredas' => self::porN($zonas($grupos['veredas'])),
            'casco' => $this->resumenDe($consulta, $lectura, array_merge(...array_values($grupos['barrios']))),
            'no_ubicados' => array_map(strval(...), array_keys($noUbicados)),
        ];
    }

    /**
     * Respuestas no anuladas con los filtros: cuántas por barrio y cuántas por barrio, pregunta y opción.
     *
     * @return Lectura
     */
    public function leer(Consulta $consulta, FiltrosConsulta $filtros): array
    {
        $barrios = [];

        foreach ($this->filtradas($consulta, $filtros)
            ->join('barrios as b', 'b.id', '=', 'r.barrio_id')
            ->groupBy('r.barrio_id', 'b.nombre')
            ->selectRaw('r.barrio_id, b.nombre as barrio, count(*) as n')
            ->orderByRaw(Colacion::sinMayusculas('b.nombre'))
            ->get() as $f) {
            /** @var stdClass $f */
            $barrios[(int) $f->barrio_id] = ['barrio' => (string) $f->barrio, 'n' => (int) $f->n];
        }

        $valores = $this->filtradas($consulta, $filtros)
            ->join('consulta_respuesta_valores as v', 'v.respuesta_id', '=', 'r.id')
            ->groupBy('r.barrio_id', 'v.pregunta_id', 'v.opcion_id')
            ->selectRaw('r.barrio_id, v.pregunta_id, v.opcion_id, count(*) as n')
            ->get()
            ->map(fn (stdClass $f): array => [
                'barrio_id' => (int) $f->barrio_id,
                'pregunta_id' => (int) $f->pregunta_id,
                'opcion_id' => (int) $f->opcion_id,
                'n' => (int) $f->n,
            ])
            ->all();

        return ['barrios' => $barrios, 'valores' => array_values($valores)];
    }

    /**
     * a ÷ b × 100 con 1 decimal. Se redondea a ÷ b × 1000 a entero y se divide entre 10, como el
     * sistema base: así las cifras son idénticas (p. ej. 23 de 80 = 28,8 y no 28,7).
     */
    public static function pct(int $a, int $b): float
    {
        return $b > 0 ? round($a / $b * 1000) / 10 : 0.0;
    }

    /** Un decimal con el mismo redondeo que pct(): ventajas y diferencias en puntos. */
    public static function decimal(float $valor): float
    {
        return round($valor * 10) / 10;
    }

    public static function margen(int $n): ?float
    {
        return $n > 0 ? round(1.96 * sqrt(0.25 / $n) * 1000) / 10 : null;
    }

    /**
     * Cuántas respuestas tiene cada opción de una pregunta, de mayor a menor, con todas las opciones;
     * los empates quedan en el orden de las opciones.
     *
     * @param  array<int, int>  $cuentas  cantidad por opción
     * @return list<Conteo>
     */
    public static function conteo(array $cuentas, ConsultaPregunta $pregunta, int $n): array
    {
        $filas = array_values($pregunta->opciones->map(fn (ConsultaOpcion $o): array => [
            'opcion' => $o->texto, 'n' => $cuentas[$o->id] ?? 0, 'pct' => self::pct($cuentas[$o->id] ?? 0, $n),
        ])->all());

        usort($filas, fn (array $a, array $b): int => $b['n'] <=> $a['n']);

        return $filas;
    }

    /**
     * Quién va adelante en la pregunta principal, ventaja, margen y la opción de la campaña de un grupo
     * de barrios (un barrio o una zona). Sin pregunta principal, solo la cantidad y el margen.
     *
     * @param  Lectura  $lectura
     * @param  list<int>  $barrios
     * @return Resumen
     */
    public function resumenDe(Consulta $consulta, array $lectura, array $barrios): array
    {
        $n = array_sum(array_map(fn (int $id): int => $lectura['barrios'][$id]['n'], $barrios));
        $principal = $consulta->preguntaPrincipal();
        $propio = $consulta->opcionCampana()?->texto;
        $conteo = [];

        if ($principal !== null) {
            $suyas = array_filter($lectura['valores'], fn (array $v): bool => in_array($v['barrio_id'], $barrios, true));
            $conteo = self::conteo(self::cuentasDe(array_values($suyas), $principal->id), $principal, $n);
        }

        $primero = $n > 0 ? ($conteo[0] ?? null) : null;
        $segundo = $n > 0 ? ($conteo[1] ?? null) : null;
        $delPropio = array_values(array_filter($conteo, fn (array $c): bool => $c['opcion'] === $propio));

        return [
            'n' => $n,
            'margen' => self::margen($n),
            'suficiente' => $n >= self::MINIMO_BARRIO,
            'lider' => $primero['opcion'] ?? null,
            'pct_lider' => $primero['pct'] ?? 0.0,
            'segundo' => $segundo['opcion'] ?? null,
            'pct_segundo' => $segundo['pct'] ?? 0.0,
            'ventaja' => self::decimal(($primero['pct'] ?? 0.0) - ($segundo['pct'] ?? 0.0)),
            'propio_pct' => $propio === null ? null : ($delPropio[0]['pct'] ?? 0.0),
        ];
    }

    /** Las no anuladas de la consulta con los filtros, como `r`. */
    private function filtradas(Consulta $consulta, FiltrosConsulta $filtros): Builder
    {
        $zona = FechaLocal::zona();

        return DB::table('consulta_respuestas as r')
            ->where('r.consulta_id', $consulta->id)
            ->where('r.anulada', false)
            ->when($filtros->barrio, fn ($q, $barrio) => $q->where('r.barrio_id', $barrio->id))
            ->when($filtros->desde, fn ($q, string $desde) => $q->where('r.capturada_en', '>=', CarbonImmutable::parse($desde, $zona)->startOfDay()->utc()))
            ->when($filtros->hasta, fn ($q, string $hasta) => $q->where('r.capturada_en', '<', CarbonImmutable::parse($hasta, $zona)->addDay()->startOfDay()->utc()));
    }

    /**
     * Cuántas respuestas tiene cada opción de una pregunta, sumando los barrios.
     *
     * @param  list<array{barrio_id: int, pregunta_id: int, opcion_id: int, n: int}>  $valores
     * @return array<int, int>
     */
    private static function cuentasDe(array $valores, int $pregunta): array
    {
        $cuentas = [];

        foreach ($valores as $v) {
            if ($v['pregunta_id'] === $pregunta) {
                $cuentas[$v['opcion_id']] = ($cuentas[$v['opcion_id']] ?? 0) + $v['n'];
            }
        }

        return $cuentas;
    }

    /**
     * Cruce (RF-CON-08): por cada opción de la principal con respuestas, de mayor a menor, cómo se
     * reparten entre las opciones de otra pregunta, en el orden de esas opciones. Null si solo hay
     * una pregunta.
     *
     * @return array{pregunta_id: int, pregunta: string, filas: list<array{opcion: string, n: int, reparto: list<Conteo>}>}|null
     */
    private function cruce(Consulta $consulta, FiltrosConsulta $filtros, ConsultaPregunta $principal, ?int $elegida): ?array
    {
        $otras = $consulta->preguntas->reject(fn (ConsultaPregunta $p): bool => $p->principal);
        /** @var ConsultaPregunta|null $pregunta */
        $pregunta = $otras->first(fn (ConsultaPregunta $p): bool => $p->id === $elegida) ?? $otras->first();

        if ($pregunta === null) {
            return null;
        }

        $celdas = [];

        foreach ($this->filtradas($consulta, $filtros)
            ->join('consulta_respuesta_valores as p', fn ($j) => $j->on('p.respuesta_id', '=', 'r.id')->where('p.pregunta_id', $principal->id))
            ->join('consulta_respuesta_valores as q', fn ($j) => $j->on('q.respuesta_id', '=', 'r.id')->where('q.pregunta_id', $pregunta->id))
            ->groupBy('p.opcion_id', 'q.opcion_id')
            ->selectRaw('p.opcion_id as fila, q.opcion_id as columna, count(*) as n')
            ->get() as $f) {
            /** @var stdClass $f */
            $celdas[(int) $f->fila][(int) $f->columna] = (int) $f->n;
        }

        $filas = [];

        foreach ($principal->opciones as $opcion) {
            $n = array_sum($celdas[$opcion->id] ?? []);

            if ($n > 0) {
                $filas[] = [
                    'opcion' => $opcion->texto,
                    'n' => $n,
                    'reparto' => array_values($pregunta->opciones->map(fn (ConsultaOpcion $o): array => [
                        'opcion' => $o->texto, 'n' => $celdas[$opcion->id][$o->id] ?? 0, 'pct' => self::pct($celdas[$opcion->id][$o->id] ?? 0, $n),
                    ])->all()),
                ];
            }
        }

        usort($filas, fn (array $a, array $b): int => $b['n'] <=> $a['n']);

        return ['pregunta_id' => $pregunta->id, 'pregunta' => $pregunta->texto, 'filas' => $filas];
    }

    /**
     * Por barrio, solo los que tienen respuestas, de más a menos (empate: por nombre).
     *
     * @param  Lectura  $lectura
     * @return list<array<string, mixed>>
     */
    private function porBarrio(Consulta $consulta, array $lectura): array
    {
        $barrios = [];

        foreach ($lectura['barrios'] as $id => $b) {
            $barrios[] = ['barrio_id' => $id, 'barrio' => $b['barrio'], ...$this->resumenDe($consulta, $lectura, [$id])];
        }

        return self::porN($barrios);
    }

    /**
     * De más a menos respuestas; el empate conserva el orden por nombre de la consulta.
     *
     * @template T of array{n: int}
     *
     * @param  list<T>  $filas
     * @return list<T>
     */
    private static function porN(array $filas): array
    {
        usort($filas, fn (array $a, array $b): int => $b['n'] <=> $a['n']);

        return $filas;
    }

    /**
     * Barrios con 30 o más donde la campaña no va adelante, o va adelante dentro del margen.
     *
     * @param  list<array<string, mixed>>  $barrios
     * @return list<array{barrio: string, detalle: string}>
     */
    private function reforzar(array $barrios, string $propio): array
    {
        $lista = [];

        foreach ($barrios as $b) {
            if ($b['suficiente'] !== true) {
                continue;
            }

            // Empatada en el primer lugar con otra que va antes en la lista: es empate técnico.
            if ($b['lider'] !== $propio && (float) $b['propio_pct'] < (float) $b['pct_lider']) {
                $puntos = self::decimal((float) $b['pct_lider'] - (float) $b['propio_pct']);
                $lista[] = ['barrio' => (string) $b['barrio'], 'detalle' => (string) __('consultas.resultados.adelante_por', [
                    'lider' => $b['lider'], 'puntos' => number_format($puntos, 1, ',', '.'),
                ])];
            } elseif ($b['lider'] !== $propio || (float) $b['ventaja'] <= (float) $b['margen']) {
                $lista[] = ['barrio' => (string) $b['barrio'], 'detalle' => (string) __('consultas.resultados.empate')];
            }
        }

        return $lista;
    }
}
