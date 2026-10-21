<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\TipoMovimiento;
use App\Models\Municipio;
use App\Support\Colacion;
use App\Support\Mapas\Ubicador;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mapa de entregas del almacén (RF-ALM-10): unidades entregadas (entregas − devoluciones, sin
 * anuladas) según el lugar guardado en cada movimiento, por municipio y por zona del plano del
 * municipio predeterminado, con las personas distintas (cédulas) de cada zona. Mismo formato que
 * MapaCampana: `referidos` son unidades y `lideres` son personas, para dibujar con MapaNivel.
 *
 * @phpstan-type Zona array{nombre: string, referidos: int, lideres: int}
 */
final class MapaEntregas
{
    private const int NO_UBICADOS = 12;

    /**
     * @return array{total: int, sin_lugar: int, municipios: list<array{departamento: string, municipio: string, referidos: int}>, barrios: list<Zona>, veredas: list<Zona>|null, casco: int|null, no_ubicados: array{total: int, nombres: list<string>}|null}
     */
    public function datos(?int $insumo, Municipio $municipio, ?Ubicador $ubicador): array
    {
        $filas = DB::table('movimiento_lineas as l')
            ->join('movimientos_almacen as m', 'm.id', '=', 'l.movimiento_id')
            ->leftJoin('barrios as b', 'b.id', '=', 'm.barrio_id')
            ->whereNull('m.anulado_en')
            ->whereIn('m.tipo', [TipoMovimiento::Entrega->value, TipoMovimiento::Devolucion->value])
            ->when($insumo !== null, fn ($q) => $q->where('l.insumo_id', $insumo))
            ->groupBy('m.cedula', 'm.municipio_id')
            ->groupByRaw('coalesce(b.municipio_id, m.municipio_id), coalesce(b.nombre, m.barrio_texto)')
            ->select('m.cedula', 'm.municipio_id')
            ->selectRaw('coalesce(b.municipio_id, m.municipio_id) as municipio_zona, coalesce(b.nombre, m.barrio_texto) as zona')
            ->selectRaw('sum(case when m.tipo = ? then l.cantidad else -l.cantidad end) as unidades', [TipoMovimiento::Entrega->value])
            ->get();

        $total = 0;
        $sinLugar = 0;
        /** @var array<int, int> $porMunicipio */
        $porMunicipio = [];
        $grupos = ['veredas' => [], 'barrios' => []];
        $noUbicados = [];

        foreach ($filas as $fila) {
            $unidades = (int) $fila->unidades;
            $total += $unidades;

            if ($fila->municipio_id === null) {
                $sinLugar += $unidades;

                continue;
            }

            $porMunicipio[(int) $fila->municipio_id] = ($porMunicipio[(int) $fila->municipio_id] ?? 0) + $unidades;

            if ($fila->zona === null || (int) $fila->municipio_zona !== $municipio->id) {
                continue;
            }

            $nombre = (string) $fila->zona;
            $lugar = $ubicador === null ? ['nivel' => 'barrios', 'zona' => $nombre] : $ubicador->ubicar($nombre);

            if ($lugar === null) {
                $noUbicados[$nombre] = $this->sumar($noUbicados[$nombre] ?? null, $unidades, (string) $fila->cedula);

                continue;
            }

            $grupos[$lugar['nivel']][$lugar['zona']] = $this->sumar($grupos[$lugar['nivel']][$lugar['zona']] ?? null, $unidades, (string) $fila->cedula);
        }

        $barrios = $this->ordenar($grupos['barrios']);

        return [
            'total' => $total,
            'sin_lugar' => $sinLugar,
            'municipios' => $this->municipios($porMunicipio),
            'barrios' => $barrios,
            'veredas' => $ubicador?->veredas === null ? null : $this->ordenar($grupos['veredas']),
            'casco' => $ubicador === null ? null : array_sum(array_column($barrios, 'referidos')),
            'no_ubicados' => $ubicador === null ? null : [
                'total' => count($noUbicados),
                'nombres' => array_slice(array_column($this->ordenar($noUbicados), 'nombre'), 0, self::NO_UBICADOS),
            ],
        ];
    }

    /**
     * @param  array{unidades: int, personas: array<string, int>}|null  $grupo
     * @return array{unidades: int, personas: array<string, int>}
     */
    private function sumar(?array $grupo, int $unidades, string $cedula): array
    {
        $grupo ??= ['unidades' => 0, 'personas' => []];
        $grupo['unidades'] += $unidades;
        $grupo['personas'][$cedula] = ($grupo['personas'][$cedula] ?? 0) + $unidades;

        return $grupo;
    }

    /**
     * Solo zonas con unidades; las personas, las que tienen algo en esa zona. De más a menos.
     *
     * @param  array<array-key, array{unidades: int, personas: array<string, int>}>  $grupos
     * @return list<Zona>
     */
    private function ordenar(array $grupos): array
    {
        $lista = [];

        foreach ($grupos as $nombre => $grupo) {
            if ($grupo['unidades'] > 0) {
                $lista[] = [
                    'nombre' => (string) $nombre,
                    'referidos' => $grupo['unidades'],
                    'lideres' => count(array_filter($grupo['personas'], fn (int $n): bool => $n > 0)),
                ];
            }
        }

        usort($lista, fn (array $a, array $b): int => [$b['referidos'], Str::lower(Str::ascii($a['nombre']))]
            <=> [$a['referidos'], Str::lower(Str::ascii($b['nombre']))]);

        return $lista;
    }

    /**
     * @param  array<int, int>  $porMunicipio
     * @return list<array{departamento: string, municipio: string, referidos: int}>
     */
    private function municipios(array $porMunicipio): array
    {
        $positivos = array_filter($porMunicipio, fn (int $n): bool => $n > 0);

        if ($positivos === []) {
            return [];
        }

        $lista = Municipio::query()->whereKey(array_keys($positivos))->orderByRaw(Colacion::es('nombre'))->get()
            ->map(fn (Municipio $m): array => ['departamento' => $m->departamento, 'municipio' => $m->nombre, 'referidos' => $positivos[$m->id]])
            ->all();
        usort($lista, fn (array $a, array $b): int => $b['referidos'] <=> $a['referidos']);

        return $lista;
    }
}
