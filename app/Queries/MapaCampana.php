<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Municipio;
use App\Models\Referido;
use App\Models\Usuario;
use App\Support\Colacion;
use App\Support\FiltrosMapa;
use App\Support\Mapas\Ubicador;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

/**
 * Datos del mapa de la campaña (RF-MAP-02): registros activos del alcance (RN-02) con los filtros
 * de RF-MAP-01, por municipio, por zona del plano (con líderes distintos, D-7) y los puestos del
 * municipio predeterminado. La coincidencia de nombres con las zonas se hace aquí (RF-MAP-03).
 *
 * @phpstan-type Zona array{nombre: string, referidos: int, lideres: int}
 * @phpstan-type DatosMapa array{
 *     total: int,
 *     municipios: list<array{departamento: string, municipio: string, referidos: int}>,
 *     puestos: list<array{puesto: string, referidos: int}>,
 *     barrios: list<Zona>,
 *     veredas: list<Zona>|null,
 *     casco: int|null,
 *     no_ubicados: array{total: int, nombres: list<string>}|null,
 * }
 */
final class MapaCampana
{
    private const int PUESTOS = 10;

    private const int NO_UBICADOS = 12;

    private const string PUESTO = "coalesce(p.nombre, referidos.puesto_texto, '')";

    /**
     * Sin ubicador (el municipio no tiene mapa de veredas ni barrios), `barrios` trae una fila por
     * barrio de la lista y no hay veredas, casco ni no ubicados.
     *
     * @return DatosMapa
     */
    public function datos(Usuario $quien, FiltrosMapa $filtros, Municipio $municipio, ?Ubicador $ubicador): array
    {
        $municipios = $this->porMunicipio($quien, $filtros);

        return [
            'total' => array_sum(array_column($municipios, 'referidos')),
            'municipios' => $municipios,
            'puestos' => $this->puestos($quien, $filtros, $municipio),
            ...$this->zonas($quien, $filtros, $municipio, $ubicador),
        ];
    }

    /**
     * Solo las zonas del plano: lo que dibujan los niveles de veredas y casco urbano (también el
     * mapa de Inicio, RF-INF-06).
     *
     * @return array{barrios: list<Zona>, veredas: list<Zona>|null, casco: int|null, no_ubicados: array{total: int, nombres: list<string>}|null}
     */
    public function zonas(Usuario $quien, FiltrosMapa $filtros, Municipio $municipio, ?Ubicador $ubicador): array
    {
        ['grupos' => $grupos, 'no_ubicados' => $noUbicados] = $this->porZona($quien, $filtros, $municipio, $ubicador);

        return [
            'barrios' => $this->ordenar($grupos['barrios']),
            'veredas' => $ubicador?->veredas === null ? null : $this->ordenar($grupos['veredas']),
            'casco' => $ubicador === null ? null : array_sum(array_column($grupos['barrios'], 'referidos')),
            'no_ubicados' => $ubicador === null ? null : [
                'total' => count($noUbicados),
                'nombres' => array_slice(array_column($this->ordenar($noUbicados), 'nombre'), 0, self::NO_UBICADOS),
            ],
        ];
    }

    private function contados(Usuario $quien, FiltrosMapa $filtros): QueryBuilder
    {
        return Referido::query()->visiblePara($quien)->filtrar($filtros->registros())->toBase();
    }

    /** @return list<array{departamento: string, municipio: string, referidos: int}> */
    private function porMunicipio(Usuario $quien, FiltrosMapa $filtros): array
    {
        return array_values($this->contados($quien, $filtros)
            ->join('municipios as m', 'm.id', '=', 'referidos.municipio_id')
            ->select('m.departamento', 'm.nombre as municipio')
            ->selectRaw('count(*) as referidos')
            ->groupBy('m.id', 'm.departamento', 'm.nombre')
            ->orderByDesc('referidos')->orderByRaw(Colacion::es('m.nombre'))->orderByRaw(Colacion::es('m.departamento'))
            ->get()
            ->map(fn (object $fila): array => [
                'departamento' => (string) $fila->departamento,
                'municipio' => (string) $fila->municipio,
                'referidos' => (int) $fila->referidos,
            ])
            ->all());
    }

    /**
     * Registros y líderes distintos por zona del plano (o por barrio, sin ubicador), y los registros
     * de los barrios que no están en el plano. Cuentan los barrios del municipio: los de su lista y
     * los escritos a mano en registros que votan allí (RF-MAP-02).
     *
     * @return array{grupos: array{veredas: array<string, array{referidos: int, lideres: array<int, true>}>, barrios: array<string, array{referidos: int, lideres: array<int, true>}>}, no_ubicados: array<string, array{referidos: int, lideres: array<int, true>}>}
     */
    private function porZona(Usuario $quien, FiltrosMapa $filtros, Municipio $municipio, ?Ubicador $ubicador): array
    {
        $filas = $this->contados($quien, $filtros)
            ->leftJoin('barrios as b', 'b.id', '=', 'referidos.barrio_id')
            ->whereRaw('coalesce(b.municipio_id, referidos.municipio_id) = ?', [$municipio->id])
            ->select('referidos.lider_id')
            ->selectRaw('coalesce(b.nombre, referidos.barrio_texto) as nombre, count(*) as referidos')
            ->groupBy('referidos.lider_id')
            ->groupByRaw('coalesce(b.nombre, referidos.barrio_texto)')
            ->get();

        $grupos = ['veredas' => [], 'barrios' => []];
        $noUbicados = [];
        /** @var array<string, array{nivel: 'veredas'|'barrios', zona: string}|false> $lugares */
        $lugares = [];

        foreach ($filas as $fila) {
            $nombre = (string) $fila->nombre;
            $cantidad = (int) $fila->referidos;
            $lider = (int) $fila->lider_id;

            if ($ubicador === null) {
                [$nivel, $zona] = ['barrios', $nombre];
            } else {
                $lugar = $lugares[$nombre] ??= $ubicador->ubicar($nombre) ?? false;

                if ($lugar === false) {
                    $noUbicados[$nombre] = $this->sumar($noUbicados[$nombre] ?? null, $cantidad, $lider);

                    continue;
                }

                [$nivel, $zona] = [$lugar['nivel'], $lugar['zona']];
            }

            $grupos[$nivel][$zona] = $this->sumar($grupos[$nivel][$zona] ?? null, $cantidad, $lider);
        }

        return ['grupos' => $grupos, 'no_ubicados' => $noUbicados];
    }

    /**
     * @param  array{referidos: int, lideres: array<int, true>}|null  $grupo
     * @return array{referidos: int, lideres: array<int, true>}
     */
    private function sumar(?array $grupo, int $cantidad, int $lider): array
    {
        $grupo ??= ['referidos' => 0, 'lideres' => []];
        $grupo['referidos'] += $cantidad;
        $grupo['lideres'][$lider] = true;

        return $grupo;
    }

    /**
     * De más a menos registros; a igual cantidad, por nombre.
     *
     * @param  array<array-key, array{referidos: int, lideres: array<int, true>}>  $grupos
     * @return list<array{nombre: string, referidos: int, lideres: int}>
     */
    private function ordenar(array $grupos): array
    {
        $lista = [];

        foreach ($grupos as $nombre => $grupo) {
            $lista[] = ['nombre' => (string) $nombre, 'referidos' => $grupo['referidos'], 'lideres' => count($grupo['lideres'])];
        }

        usort($lista, fn (array $a, array $b): int => [$b['referidos'], Str::lower(Str::ascii($a['nombre']))]
            <=> [$a['referidos'], Str::lower(Str::ascii($b['nombre']))]);

        return $lista;
    }

    /**
     * Los 10 puestos donde más votan en el municipio predeterminado (por id, no por nombre): de
     * la lista o escritos, sin distinguir mayúsculas, con la escritura del registro más antiguo.
     *
     * @return list<array{puesto: string, referidos: int}>
     */
    private function puestos(Usuario $quien, FiltrosMapa $filtros, Municipio $municipio): array
    {
        return array_values($this->contados($quien, $filtros)
            ->leftJoin('puestos as p', 'p.id', '=', 'referidos.puesto_id')
            ->where('referidos.municipio_id', $municipio->id)
            ->whereRaw(self::PUESTO." <> ''")
            ->selectRaw('(array_agg('.self::PUESTO.' order by referidos.id))[1] as puesto')
            ->selectRaw('count(*) as referidos')
            ->groupByRaw('lower('.self::PUESTO.')')
            ->orderByDesc('referidos')->orderByRaw(Colacion::sinMayusculas(self::PUESTO))
            ->limit(self::PUESTOS)
            ->get()
            ->map(fn (object $fila): array => ['puesto' => (string) $fila->puesto, 'referidos' => (int) $fila->referidos])
            ->all());
    }
}
