<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\DecisionVoto;
use App\Enums\RangoEdad;
use App\Models\Consulta;
use App\Support\Colacion;
use App\Support\FechaLocal;
use App\Support\FiltrosConsulta;
use App\Support\Mapas\Ubicador;
use App\Support\PreguntasConsulta;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * Resultados de una consulta (RF-CON-08) y sus totales por zona del plano (RF-CON-09). Siempre sin
 * las anuladas y con los filtros. Las respuestas llegan agrupadas por barrio y combinación de
 * respuestas (con su cantidad): pocas filas aunque haya miles de respuestas.
 *
 * Fórmulas: porcentaje = a ÷ b × 100 con 1 decimal (0 si b = 0); margen de error (95 %) =
 * 1,96 × √(0,25 ÷ n) × 100 con 1 decimal (vacío si n = 0).
 *
 * @phpstan-type Tupla array{barrio_id: int, barrio: string, intencion: string, segunda: string, decision: string, problema: string, edad: string, n: int}
 * @phpstan-type Conteo array{opcion: string, n: int, pct: float}
 * @phpstan-type Resumen array{n: int, margen: float|null, suficiente: bool, lider: string|null, pct_lider: float, segundo: string|null, pct_segundo: float, ventaja: float, blando_pct: float, propio_pct: float|null}
 */
final class ResultadosConsulta
{
    /** Consultas mínimas en un barrio para decir quién va adelante. */
    public const int MINIMO_BARRIO = 30;

    /**
     * @param  list<Tupla>|null  $tuplas  las ya leídas con estos filtros (la pestaña Mapa las comparte)
     * @return array<string, mixed>
     */
    public function calcular(Consulta $consulta, FiltrosConsulta $filtros, ?array $tuplas = null): array
    {
        $tuplas ??= $this->tuplas($consulta, $filtros);
        $n = self::suma($tuplas);
        $candidatos = $consulta->candidatos;
        $propio = $consulta->candidato_propio;
        $barrios = $this->porBarrio($consulta, $tuplas);

        return [
            'n' => $n,
            'margen' => self::margen($n),
            'confianza' => 95,
            'intencion' => self::conteo($tuplas, 'intencion', $candidatos),
            'segunda' => self::conteo($tuplas, 'segunda', PreguntasConsulta::opciones($consulta, 'segunda'), soloConRespuestas: true),
            'decision' => self::conteo($tuplas, 'decision', PreguntasConsulta::opciones($consulta, 'decision')),
            'problema' => self::conteo($tuplas, 'problema', $consulta->problemas),
            'edad' => array_map(function (RangoEdad $rango) use ($tuplas, $n, $candidatos): array {
                $suyas = array_values(array_filter($tuplas, fn (array $t): bool => $t['edad'] === $rango->value));

                return [
                    'edad' => $rango->value,
                    'n' => self::suma($suyas),
                    'pct' => self::pct(self::suma($suyas), $n),
                    'intencion' => array_slice(self::conteo($suyas, 'intencion', $candidatos), 0, 3),
                ];
            }, RangoEdad::cases()),
            'blando' => $this->blando($tuplas, $candidatos),
            'segunda_blandos' => $this->segundaBlandos($consulta, $tuplas),
            'barrios' => $barrios,
            'reforzar' => $propio === null ? null : $this->reforzar($barrios, $propio),
        ];
    }

    /**
     * Totales por zona del plano del municipio (RF-CON-09): barrios, veredas, el casco urbano
     * (todos los barrios juntos) y los barrios de la lista que no están en el plano.
     *
     * @param  list<Tupla>|null  $tuplas  las ya leídas con estos filtros
     * @return array{barrios: list<array<string, mixed>>, veredas: list<array<string, mixed>>, casco: array<string, mixed>, no_ubicados: list<string>}
     */
    public function porZona(Consulta $consulta, FiltrosConsulta $filtros, Ubicador $ubicador, ?array $tuplas = null): array
    {
        $grupos = ['barrios' => [], 'veredas' => []];
        $noUbicados = [];
        $lugares = [];

        foreach ($tuplas ?? $this->tuplas($consulta, $filtros) as $t) {
            $lugar = $lugares[$t['barrio_id']] ??= $ubicador->ubicar($t['barrio']) ?? false;

            if ($lugar === false) {
                $noUbicados[$t['barrio']] = ($noUbicados[$t['barrio']] ?? 0) + $t['n'];

                continue;
            }

            $grupos[$lugar['nivel']][$lugar['zona']][] = $t;
        }

        arsort($noUbicados);
        /** @param  array<string, list<Tupla>>  $porZona */
        $zonas = function (array $porZona) use ($consulta): array {
            $lista = [];

            foreach ($porZona as $zona => $tuplas) {
                $lista[] = ['nombre' => (string) $zona, ...$this->resumen($consulta, $tuplas)];
            }

            return $lista;
        };

        return [
            'barrios' => self::porN($zonas($grupos['barrios'])),
            'veredas' => self::porN($zonas($grupos['veredas'])),
            'casco' => $this->resumen($consulta, array_merge(...array_values($grupos['barrios']))),
            'no_ubicados' => array_map(strval(...), array_keys($noUbicados)),
        ];
    }

    /**
     * Respuestas no anuladas con los filtros, agrupadas por barrio y combinación de respuestas.
     *
     * @return list<Tupla>
     */
    public function tuplas(Consulta $consulta, FiltrosConsulta $filtros): array
    {
        $zona = FechaLocal::zona();

        return array_values($consulta->respuestas()->getQuery()->toBase()
            ->join('barrios as b', 'b.id', '=', 'consulta_respuestas.barrio_id')
            ->where('consulta_respuestas.anulada', false)
            ->when($filtros->barrio, fn ($q, $barrio) => $q->where('consulta_respuestas.barrio_id', $barrio->id))
            ->when($filtros->desde, fn ($q, string $desde) => $q->where('consulta_respuestas.capturada_en', '>=', CarbonImmutable::parse($desde, $zona)->startOfDay()->utc()))
            ->when($filtros->hasta, fn ($q, string $hasta) => $q->where('consulta_respuestas.capturada_en', '<', CarbonImmutable::parse($hasta, $zona)->addDay()->startOfDay()->utc()))
            ->groupBy('consulta_respuestas.barrio_id', 'b.nombre', 'intencion', 'segunda', 'decision', 'problema', 'edad')
            ->selectRaw('consulta_respuestas.barrio_id, b.nombre as barrio, intencion, segunda, decision, problema, edad, count(*) as n')
            ->orderByRaw(Colacion::sinMayusculas('b.nombre'))
            ->get()
            ->map(fn (stdClass $f): array => [
                'barrio_id' => (int) $f->barrio_id,
                'barrio' => (string) $f->barrio,
                'intencion' => (string) $f->intencion,
                'segunda' => (string) $f->segunda,
                'decision' => (string) $f->decision,
                'problema' => (string) $f->problema,
                'edad' => (string) $f->edad,
                'n' => (int) $f->n,
            ])
            ->all());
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
     * Cuántas respuestas tiene cada opción, de mayor a menor; los empates quedan en el orden de
     * las opciones. Con `soloConRespuestas`, se omiten las opciones sin respuestas.
     *
     * @param  list<Tupla>  $tuplas
     * @param  list<string>  $opciones
     * @return list<Conteo>
     */
    public static function conteo(array $tuplas, string $campo, array $opciones, bool $soloConRespuestas = false): array
    {
        $cuenta = array_fill_keys($opciones, 0);

        foreach ($tuplas as $t) {
            $cuenta[$t[$campo]] = ($cuenta[$t[$campo]] ?? 0) + $t['n'];
        }

        $n = self::suma($tuplas);
        $filas = [];

        foreach ($cuenta as $opcion => $cantidad) {
            if (! $soloConRespuestas || $cantidad > 0) {
                $filas[] = ['opcion' => (string) $opcion, 'n' => $cantidad, 'pct' => self::pct($cantidad, $n)];
            }
        }

        usort($filas, fn (array $a, array $b): int => $b['n'] <=> $a['n']);

        return $filas;
    }

    /** @param  list<Tupla>  $tuplas */
    public static function suma(array $tuplas): int
    {
        return array_sum(array_column($tuplas, 'n'));
    }

    /**
     * Quién va adelante, ventaja, margen, voto blando y el candidato de la campaña de un grupo de
     * respuestas (un barrio o una zona).
     *
     * @param  list<Tupla>  $tuplas
     * @return Resumen
     */
    public function resumen(Consulta $consulta, array $tuplas): array
    {
        $n = self::suma($tuplas);
        $intencion = self::conteo($tuplas, 'intencion', $consulta->candidatos);
        $primero = $n > 0 ? ($intencion[0] ?? null) : null;
        $segundo = $n > 0 ? ($intencion[1] ?? null) : null;
        $propio = $consulta->candidato_propio;
        $delPropio = array_values(array_filter($intencion, fn (array $c): bool => $c['opcion'] === $propio));

        return [
            'n' => $n,
            'margen' => self::margen($n),
            'suficiente' => $n >= self::MINIMO_BARRIO,
            'lider' => $primero['opcion'] ?? null,
            'pct_lider' => $primero['pct'] ?? 0.0,
            'segundo' => $segundo['opcion'] ?? null,
            'pct_segundo' => $segundo['pct'] ?? 0.0,
            'ventaja' => self::decimal(($primero['pct'] ?? 0.0) - ($segundo['pct'] ?? 0.0)),
            'blando_pct' => self::pct(self::blandas($tuplas), $n),
            'propio_pct' => $propio === null ? null : ($delPropio[0]['pct'] ?? 0.0),
        ];
    }

    /**
     * Por barrio, solo los que tienen respuestas, de más a menos (empate: por nombre).
     *
     * @param  list<Tupla>  $tuplas
     * @return list<array<string, mixed>>
     */
    private function porBarrio(Consulta $consulta, array $tuplas): array
    {
        $grupos = [];

        foreach ($tuplas as $t) {
            $grupos[$t['barrio_id']]['barrio'] = $t['barrio'];
            $grupos[$t['barrio_id']]['tuplas'][] = $t;
        }

        $barrios = [];

        foreach ($grupos as $id => $g) {
            $barrios[] = ['barrio_id' => $id, 'barrio' => $g['barrio'], ...$this->resumen($consulta, $g['tuplas'])];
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
     * Voto blando de cada candidato con votantes: "puede cambiar" o "no ha decidido".
     *
     * @param  list<Tupla>  $tuplas
     * @param  list<string>  $candidatos
     * @return list<array{opcion: string, votantes: int, blandos: int, pct: float}>
     */
    private function blando(array $tuplas, array $candidatos): array
    {
        $filas = [];

        foreach ($candidatos as $candidato) {
            $suyas = array_values(array_filter($tuplas, fn (array $t): bool => $t['intencion'] === $candidato));
            $votantes = self::suma($suyas);

            if ($votantes > 0) {
                $blandos = self::blandas($suyas);
                $filas[] = ['opcion' => $candidato, 'votantes' => $votantes, 'blandos' => $blandos, 'pct' => self::pct($blandos, $votantes)];
            }
        }

        return $filas;
    }

    /**
     * Segunda opción del voto blando que no es de la campaña (o de todo el voto blando, sin
     * candidato de la campaña).
     *
     * @param  list<Tupla>  $tuplas
     * @return array{rivales: bool, n: int, opciones: list<Conteo>}
     */
    private function segundaBlandos(Consulta $consulta, array $tuplas): array
    {
        $propio = $consulta->candidato_propio;
        $blandas = array_values(array_filter($tuplas, fn (array $t): bool => self::esBlanda($t) && ($propio === null || $t['intencion'] !== $propio)));

        return [
            'rivales' => $propio !== null,
            'n' => self::suma($blandas),
            'opciones' => self::conteo($blandas, 'segunda', PreguntasConsulta::opciones($consulta, 'segunda'), soloConRespuestas: true),
        ];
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

            // Empatada en el primer lugar con otro que va antes en la lista: es empate técnico.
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

    /** @param  list<Tupla>  $tuplas */
    private static function blandas(array $tuplas): int
    {
        return self::suma(array_values(array_filter($tuplas, self::esBlanda(...))));
    }

    /** @param  Tupla  $tupla */
    private static function esBlanda(array $tupla): bool
    {
        return DecisionVoto::tryFrom($tupla['decision'])?->esBlando() === true;
    }
}
