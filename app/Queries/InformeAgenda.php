<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\EstadoEvento;
use App\Enums\Rol;
use App\Models\AgendaEvento;
use App\Models\Usuario;
use App\Support\FechaLocal;
use App\Support\RangoFechas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Informe de la agenda (RF-AGE-09): por responsable (eventos, realizadas, canceladas, pendientes,
 * reprogramaciones y asistentes reales), quiénes no han programado y las cifras, en un rango de
 * fechas locales.
 *
 * @phpstan-type FilaResponsable array{id: int|null, responsable: string, rol: string|null, eventos: int, realizadas: int, canceladas: int, pendientes: int, reprogramaciones: int, asistentes: int, ultimo: string|null}
 */
final class InformeAgenda
{
    /** @return array{desde: string|null, hasta: string|null} */
    public static function filtros(Request $request): array
    {
        $fecha = function (mixed $valor): ?string {
            return is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1
                && checkdate((int) substr($valor, 5, 2), (int) substr($valor, 8, 2), (int) substr($valor, 0, 4)) ? $valor : null;
        };

        $filtros = ['desde' => $fecha($request->query('desde')), 'hasta' => $fecha($request->query('hasta'))];
        RangoFechas::exigirOrden($filtros['desde'], $filtros['hasta']);

        return $filtros;
    }

    /**
     * @param  array{desde: string|null, hasta: string|null}  $filtros
     * @return Builder<AgendaEvento>
     */
    public function eventos(array $filtros): Builder
    {
        $zona = FechaLocal::zona();

        return AgendaEvento::query()
            ->when($filtros['desde'], fn (Builder $q, string $d) => $q->where('inicio', '>=', CarbonImmutable::createFromFormat('!Y-m-d', $d, $zona)->utc()))
            ->when($filtros['hasta'], fn (Builder $q, string $h) => $q->where('inicio', '<', CarbonImmutable::createFromFormat('!Y-m-d', $h, $zona)->addDay()->utc()));
    }

    /**
     * @param  array{desde: string|null, hasta: string|null}  $filtros
     * @return array{cifras: array{eventos: int, realizadas: int, canceladas: int, asistentes: int}, responsables: list<FilaResponsable>, sin_programar: list<array{codigo: string, nombre: string, rol: string}>}
     */
    public function datos(array $filtros): array
    {
        $realizada = EstadoEvento::Realizada->value;
        $cancelada = EstadoEvento::Cancelada->value;
        $filas = $this->eventos($filtros)->toBase()
            ->groupBy('responsable_id')
            ->select('responsable_id')
            ->selectRaw('count(*) as eventos')
            ->selectRaw('count(*) filter (where estado = ?) as realizadas', [$realizada])
            ->selectRaw('count(*) filter (where estado = ?) as canceladas', [$cancelada])
            ->selectRaw('coalesce(sum(reprogramaciones), 0) as reprogramaciones')
            ->selectRaw('coalesce(sum(asistentes_reales) filter (where estado = ?), 0) as asistentes', [$realizada])
            ->selectRaw('max(inicio) as ultimo')
            ->get();

        $usuarios = Usuario::query()->whereKey($filas->pluck('responsable_id')->filter()->all())->get(['id', 'codigo', 'nombre', 'rol'])->keyBy('id');
        $responsables = array_values($filas->map(function (object $f) use ($usuarios): array {
            $usuario = $f->responsable_id === null ? null : $usuarios->get((int) $f->responsable_id);

            return [
                'id' => $usuario?->id,
                'responsable' => $usuario === null ? (string) __('agenda.excel.sin_responsable') : "{$usuario->codigo} · {$usuario->nombre}",
                'rol' => $usuario?->rol->etiqueta(),
                'eventos' => (int) $f->eventos,
                'realizadas' => (int) $f->realizadas,
                'canceladas' => (int) $f->canceladas,
                'pendientes' => (int) $f->eventos - (int) $f->realizadas - (int) $f->canceladas,
                'reprogramaciones' => (int) $f->reprogramaciones,
                'asistentes' => (int) $f->asistentes,
                'ultimo' => $f->ultimo === null ? null : CarbonImmutable::parse((string) $f->ultimo)->setTimezone(FechaLocal::zona())->toDateString(),
            ];
        })->sortBy([['eventos', 'desc'], ['responsable', 'asc']])->all());

        $conEventos = $filas->pluck('responsable_id')->filter()->all();
        $sinProgramar = array_values(Usuario::query()->activos()->whereIn('rol', [Rol::Lider->value, Rol::Coordinador->value])->where('soporte', false)
            ->whereNotIn('id', $conEventos)->orderByRaw('lower(codigo)')->get(['codigo', 'nombre', 'rol'])
            ->map(fn (Usuario $u): array => ['codigo' => $u->codigo, 'nombre' => $u->nombre, 'rol' => $u->rol->etiqueta()])->all());

        return [
            'cifras' => [
                'eventos' => array_sum(array_column($responsables, 'eventos')),
                'realizadas' => array_sum(array_column($responsables, 'realizadas')),
                'canceladas' => array_sum(array_column($responsables, 'canceladas')),
                'asistentes' => array_sum(array_column($responsables, 'asistentes')),
            ],
            'responsables' => $responsables,
            'sin_programar' => $sinProgramar,
        ];
    }
}
