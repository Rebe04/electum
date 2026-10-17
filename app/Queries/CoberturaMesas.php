<?php

declare(strict_types=1);

namespace App\Queries;

use App\Support\Colacion;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Cobertura de mesas (RF-TES-08), en PostgreSQL: por cada puesto activo, con todos los testigos
 * activos de la campaña (sin alcance, RN-04), cuántas mesas tienen testigo, cuáles no y cuáles
 * tienen más de uno.
 */
final class CoberturaMesas
{
    /** Cada mesa asignada a un testigo activo, una fila por testigo y mesa. */
    private const string ASIGNADAS = <<<'SQL'
        asignadas as (
            select t.puesto_id, (jsonb_array_elements_text(t.mesas))::int as mesa
            from testigos t
            where t.activo and t.mesas is not null
        )
        SQL;

    /**
     * Solo los totales de mesas de `calcular()` (RF-INF-06): mesas definidas de los puestos activos
     * y cuántas de ellas tienen al menos un testigo activo.
     *
     * @return array{con_testigo: int, definidas: int}
     */
    public function totales(): array
    {
        $asignadas = self::ASIGNADAS;
        $fila = DB::selectOne(<<<SQL
            with {$asignadas}
            select
                (select coalesce(sum(p.mesas), 0) from puestos p where p.activo and p.mesas is not null) as definidas,
                (select count(*) from (
                    select distinct a.puesto_id, a.mesa from asignadas a
                    join puestos p on p.id = a.puesto_id
                    where p.activo and a.mesa between 1 and p.mesas
                ) cubiertas) as con_testigo
            SQL);

        return ['con_testigo' => (int) $fila->con_testigo, 'definidas' => (int) $fila->definidas];
    }

    /**
     * @return array{puestos: list<array{municipio: string, puesto: string, mesas: int|null, testigos: int, cubiertas: int, sin_testigo: int|null, cobertura: int|null, lista_sin_testigo: string|null, repetidas: string}>, totales: array{testigos: int, mesas_definidas: int, mesas_con_testigo: int, cobertura: int|null}}
     */
    public function calcular(): array
    {
        $orden = Colacion::sinMayusculas('m.nombre').', '.Colacion::sinMayusculas('p.nombre').', p.id';

        $asignadas = self::ASIGNADAS;
        $filas = DB::select(<<<SQL
            with {$asignadas}
            select
                m.nombre || ' (' || m.departamento || ')' as municipio,
                p.nombre as puesto,
                p.mesas,
                (select count(*) from testigos t where t.puesto_id = p.id and t.activo) as testigos,
                (select count(distinct a.mesa) from asignadas a
                    where a.puesto_id = p.id and (p.mesas is null or a.mesa between 1 and p.mesas)) as cubiertas,
                (select string_agg(g::text, ', ' order by g) from generate_series(1, coalesce(p.mesas, 0)) g
                    where not exists (select 1 from asignadas a where a.puesto_id = p.id and a.mesa = g)) as lista_sin_testigo,
                (select string_agg(r.mesa::text, ', ' order by r.mesa) from
                    (select a.mesa from asignadas a where a.puesto_id = p.id group by a.mesa having count(*) > 1) r) as repetidas
            from puestos p
            join municipios m on m.id = p.municipio_id
            where p.activo
            order by {$orden}
            SQL);

        $puestos = array_map(function (stdClass $f): array {
            $mesas = $f->mesas === null ? null : (int) $f->mesas;
            $cubiertas = (int) $f->cubiertas;

            return [
                'municipio' => (string) $f->municipio,
                'puesto' => (string) $f->puesto,
                'mesas' => $mesas,
                'testigos' => (int) $f->testigos,
                'cubiertas' => $cubiertas,
                'sin_testigo' => $mesas === null ? null : $mesas - $cubiertas,
                'cobertura' => $mesas === null || $mesas === 0 ? null : (int) round($cubiertas / $mesas * 100),
                'lista_sin_testigo' => $mesas === null ? null : ($f->lista_sin_testigo ?? '—'),
                'repetidas' => $f->repetidas ?? '—',
            ];
        }, $filas);

        $definidos = array_filter($puestos, fn (array $p): bool => $p['mesas'] !== null);
        $mesasDefinidas = array_sum(array_column($definidos, 'mesas'));
        $conTestigo = array_sum(array_column($definidos, 'cubiertas'));

        return [
            'puestos' => array_values($puestos),
            'totales' => [
                'testigos' => array_sum(array_column($puestos, 'testigos')),
                'mesas_definidas' => $mesasDefinidas,
                'mesas_con_testigo' => $conTestigo,
                'cobertura' => $mesasDefinidas === 0 ? null : (int) round($conTestigo / $mesasDefinidas * 100),
            ],
        ];
    }
}
