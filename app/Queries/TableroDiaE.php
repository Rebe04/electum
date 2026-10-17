<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\Rol;
use App\Models\Candidato;
use App\Models\ReporteMesa;
use App\Models\Usuario;
use App\Support\AlertasE14;
use App\Support\Colacion;
use App\Support\FechaLocal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Tablero del Día E (RF-DIA-07, RF-DIA-08) y su exportación (RF-DIA-09). Todo se calcula solo con
 * los reportes que el usuario puede ver (RN-04): el tablero de un coordinador puede diferir del del
 * administrador. Principal de cada mesa: la hora más reciente (milisegundos) y, si empatan, el id
 * mayor; solo los principales cuentan en el consolidado, las mesas reportadas y el avance.
 */
final class TableroDiaE
{
    /** Reportes en la lista del tablero (los más recientes); el Excel los trae todos. */
    public const int MAXIMO_LISTA = 400;

    /**
     * @return array{
     *     mesas_total: int, mesas_reportadas: int, porcentaje_mesas: int|null, votos_urna: int, blanco: int,
     *     nulos: int, no_marcados: int, candidatos: int, alertas: int, total_reportes: int,
     *     consolidado: list<array{candidato_id: int, posicion: int, nombre: string, votos: int, porcentaje: float|int}>,
     *     avance: list<array{puesto_id: int, municipio: string, puesto: string, mesas: int|null, reportadas: int, pendientes: list<int>|null}>,
     *     reportes: list<array<string, mixed>>
     * }
     */
    public function calcular(Usuario $quien, ?int $limite = self::MAXIMO_LISTA): array
    {
        $reportes = $this->reportes($quien);
        $principales = array_values(array_filter($reportes, fn (array $r): bool => $r['principal']));
        $avance = $this->avance($quien, $principales);
        $mesasTotal = array_sum(array_map(fn (array $p): int => $p['mesas'] ?? 0, $avance));

        return [
            'mesas_total' => $mesasTotal,
            'mesas_reportadas' => count($principales),
            'porcentaje_mesas' => $mesasTotal > 0 ? (int) round(count($principales) / $mesasTotal * 100) : null,
            'votos_urna' => $this->suma($principales, 'votos_urna'),
            'blanco' => $this->suma($principales, 'blanco'),
            'nulos' => $this->suma($principales, 'nulos'),
            'no_marcados' => $this->suma($principales, 'no_marcados'),
            'candidatos' => Candidato::query()->where('activo', true)->count(),
            'alertas' => count(array_filter($reportes, fn (array $r): bool => $r['alertas'] !== [])),
            'total_reportes' => count($reportes),
            'consolidado' => $this->consolidado($principales),
            'avance' => $avance,
            'reportes' => $limite === null ? $reportes : array_slice($reportes, 0, $limite),
        ];
    }

    /**
     * Detalle de un reporte visible (RF-DIA-08), con los votos por nombre de candidato y sus alertas.
     *
     * @return array<string, mixed>
     */
    public function detalle(Usuario $quien, int $id): array
    {
        $reporte = ReporteMesa::query()->visiblePara($quien)->findOrFail($id);
        $deLaMesa = $this->reportes($quien, $reporte->puesto_id, $reporte->mesa);
        $fila = array_values(array_filter($deLaMesa, fn (array $r): bool => $r['id'] === $reporte->id))[0];
        $nombres = Candidato::query()->pluck('nombre', 'id');

        return [
            'id' => $fila['id'],
            'puesto' => $fila['puesto'],
            'municipio' => $fila['municipio'],
            'mesa' => $fila['mesa'],
            'testigo' => $fila['testigo'],
            'telefono' => $fila['telefono'],
            'hora' => $fila['hora'],
            'alertas' => $fila['alertas'],
            'sufragantes' => $fila['sufragantes'],
            'votos_urna' => $fila['votos_urna'],
            'votos' => array_map(fn (array $v): array => ['nombre' => (string) $nombres[$v['candidato_id']], 'votos' => $v['votos']], $fila['votos']),
            'blanco' => $fila['blanco'],
            'nulos' => $fila['nulos'],
            'no_marcados' => $fila['no_marcados'],
            'observaciones' => $fila['observaciones'],
            'foto' => route('diae.foto', $fila['id'], false),
        ];
    }

    /**
     * Reportes visibles, de la hora más reciente a la más antigua (empate: id mayor), con sus votos
     * (en el orden del tarjetón), el total de candidatos, las alertas y si es el principal de su mesa.
     *
     * @return list<array{id: int, puesto_id: int, puesto: string, municipio: string, mesa: int, sufragantes: int|null, votos_urna: int, blanco: int, nulos: int, no_marcados: int, observaciones: string|null, hora: string, testigo: string, telefono: string|null, votos: list<array{candidato_id: int, votos: int}>, total_candidatos: int, alertas: list<string>, principal: bool}>
     */
    public function reportes(Usuario $quien, ?int $puesto = null, ?int $mesa = null): array
    {
        $filas = $this->visibles($quien, $puesto, $mesa)
            ->join('puestos as p', 'p.id', '=', 'r.puesto_id')
            ->join('municipios as m', 'm.id', '=', 'p.municipio_id')
            ->selectRaw("r.id, r.puesto_id, r.mesa, r.sufragantes, r.votos_urna, r.blanco, r.nulos, r.no_marcados, r.observaciones,
                coalesce(r.actualizado_en, r.creado_en) as hora, p.nombre as puesto, m.nombre || ' (' || m.departamento || ')' as municipio,
                t.nombre_completo as testigo, t.telefono")
            ->orderByRaw('coalesce(r.actualizado_en, r.creado_en) desc, r.id desc')
            ->get();

        $votos = [];

        foreach ($this->visibles($quien, $puesto, $mesa)
            ->join('reporte_votos as v', 'v.reporte_id', '=', 'r.id')
            ->join('candidatos as c', 'c.id', '=', 'v.candidato_id')
            ->orderBy('c.orden')->orderBy('c.id')
            ->get(['v.reporte_id', 'v.candidato_id', 'v.votos']) as $v) {
            $votos[(int) $v->reporte_id][(int) $v->candidato_id] = (int) $v->votos;
        }

        $zona = FechaLocal::zona();
        $reportes = [];
        $firmas = [];
        $vistas = [];

        foreach ($filas as $f) {
            /** @var stdClass $f */
            $id = (int) $f->id;
            $deCandidatos = $votos[$id] ?? [];
            $clave = $f->puesto_id.':'.$f->mesa;
            $reporte = [
                'id' => $id,
                'puesto_id' => (int) $f->puesto_id,
                'puesto' => (string) $f->puesto,
                'municipio' => (string) $f->municipio,
                'mesa' => (int) $f->mesa,
                'sufragantes' => $f->sufragantes === null ? null : (int) $f->sufragantes,
                'votos_urna' => (int) $f->votos_urna,
                'blanco' => (int) $f->blanco,
                'nulos' => (int) $f->nulos,
                'no_marcados' => (int) $f->no_marcados,
                'observaciones' => $f->observaciones === null ? null : (string) $f->observaciones,
                'hora' => CarbonImmutable::parse((string) $f->hora)->setTimezone($zona)->toIso8601String(),
                'testigo' => (string) $f->testigo,
                'telefono' => $f->telefono === null ? null : (string) $f->telefono,
                'votos' => array_map(fn (int $c, int $n): array => ['candidato_id' => $c, 'votos' => $n], array_keys($deCandidatos), $deCandidatos),
                'total_candidatos' => array_sum($deCandidatos),
                'alertas' => AlertasE14::de((int) $f->votos_urna, $f->sufragantes === null ? null : (int) $f->sufragantes, $deCandidatos, (int) $f->blanco, (int) $f->nulos, (int) $f->no_marcados),
                // En este orden, el primero de cada mesa es el de hora más reciente (y, si empatan, id mayor).
                'principal' => ! isset($vistas[$clave]),
            ];
            $vistas[$clave] = true;
            ksort($deCandidatos);
            $firmas[$clave][implode('|', [$f->votos_urna, $f->blanco, $f->nulos, $f->no_marcados, json_encode($deCandidatos)])] = true;
            $reportes[] = $reporte;
        }

        // (c) de RF-DIA-06: reportes visibles de la misma mesa con cifras distintas.
        foreach ($reportes as $i => $r) {
            if (count($firmas[$r['puesto_id'].':'.$r['mesa']]) > 1) {
                $reportes[$i]['alertas'][] = (string) __('dia.alertas.distinto');
            }
        }

        return $reportes;
    }

    /**
     * Consolidado de los principales: activos (aunque sumen 0) e inactivos con votos; % sobre los
     * votos de candidatos más los en blanco, a 1 decimal; de más a menos votos y luego por el orden.
     *
     * @param  list<array<string, mixed>>  $principales
     * @return list<array{candidato_id: int, posicion: int, nombre: string, votos: int, porcentaje: float|int}>
     */
    private function consolidado(array $principales): array
    {
        $votos = [];

        foreach ($principales as $r) {
            foreach ($r['votos'] as $v) {
                $votos[$v['candidato_id']] = ($votos[$v['candidato_id']] ?? 0) + $v['votos'];
            }
        }

        $divisor = array_sum($votos) + $this->suma($principales, 'blanco');
        $filas = [];

        foreach (Candidato::query()->orderBy('orden')->orderBy('id')->get(['id', 'nombre', 'activo']) as $c) {
            $suyos = $votos[$c->id] ?? 0;

            if ($c->activo || $suyos > 0) {
                $filas[] = [
                    'candidato_id' => $c->id,
                    // Lugar en el tarjetón: da a cada candidato el mismo color aunque cambie el orden por votos.
                    'posicion' => count($filas),
                    'nombre' => $c->nombre,
                    'votos' => $suyos,
                    'porcentaje' => $divisor > 0 ? round($suyos / $divisor * 100, 1) : 0,
                ];
            }
        }

        // usort es estable: con los mismos votos queda el orden del tarjetón.
        usort($filas, fn (array $a, array $b): int => $b['votos'] <=> $a['votos']);

        return $filas;
    }

    /**
     * Avance por puesto: el admin, todos los puestos activos; el coordinador, los activos donde está
     * alguno de los testigos que registró (activo o retirado). Por municipio y puesto.
     *
     * @param  list<array<string, mixed>>  $principales
     * @return list<array{puesto_id: int, municipio: string, puesto: string, mesas: int|null, reportadas: int, pendientes: list<int>|null}>
     */
    private function avance(Usuario $quien, array $principales): array
    {
        $reportadas = [];

        foreach ($principales as $r) {
            $reportadas[$r['puesto_id']][$r['mesa']] = true;
        }

        $puestos = DB::table('puestos as p')
            ->join('municipios as m', 'm.id', '=', 'p.municipio_id')
            ->where('p.activo', true)
            ->when($quien->rol !== Rol::Admin, fn (Builder $q) => $q->whereExists(fn (Builder $t) => $t
                ->from('testigos')->whereColumn('testigos.puesto_id', 'p.id')->where('testigos.registrado_por', $quien->id)))
            ->orderByRaw(Colacion::sinMayusculas('m.nombre').', '.Colacion::sinMayusculas('p.nombre').', p.id')
            ->selectRaw("p.id, p.nombre, p.mesas, m.nombre || ' (' || m.departamento || ')' as municipio")
            ->get();

        $avance = [];

        foreach ($puestos as $p) {
            /** @var stdClass $p */
            $mesas = $p->mesas === null ? null : (int) $p->mesas;
            $suyas = $reportadas[(int) $p->id] ?? [];
            $avance[] = [
                'puesto_id' => (int) $p->id,
                'municipio' => (string) $p->municipio,
                'puesto' => (string) $p->nombre,
                'mesas' => $mesas,
                'reportadas' => count($suyas),
                'pendientes' => $mesas === null || $mesas < 1
                    ? null
                    : array_values(array_filter(range(1, $mesas), fn (int $n): bool => ! isset($suyas[$n]))),
            ];
        }

        return $avance;
    }

    /** Reportes que el usuario puede ver (RN-04), opcionalmente de una mesa. */
    private function visibles(Usuario $quien, ?int $puesto, ?int $mesa): Builder
    {
        return DB::table('reportes_mesa as r')
            ->join('testigos as t', 't.id', '=', 'r.testigo_id')
            ->when($quien->rol !== Rol::Admin, fn (Builder $q) => $q->where('t.registrado_por', $quien->id))
            ->when($puesto !== null, fn (Builder $q) => $q->where('r.puesto_id', $puesto)->where('r.mesa', $mesa));
    }

    /** @param  list<array<string, mixed>>  $reportes */
    private function suma(array $reportes, string $campo): int
    {
        return array_sum(array_column($reportes, $campo));
    }
}
