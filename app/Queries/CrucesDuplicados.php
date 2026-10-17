<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\EstadoReferido;
use App\Enums\Rol;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Cruces de duplicados (RF-DUP-01): cédulas con más de un registro activo (cada uno de un líder
 * distinto, por el índice único) y al menos uno en el alcance de quien consulta (RN-02).
 */
final class CrucesDuplicados
{
    public const int POR_PAGINA = 50;

    /**
     * Primero el cruce con el registro más reciente; dentro de cada cruce, del más antiguo al más reciente.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginar(Usuario $quien): LengthAwarePaginator
    {
        $admin = $quien->rol === Rol::Admin;

        $cedulas = $this->cedulas($quien)
            ->selectRaw('max(referidos.creado_en) as ultimo')
            ->orderByDesc('ultimo')
            ->orderBy('cedula')
            ->paginate(self::POR_PAGINA, pageName: 'pagina');

        /** @var list<string> $enPagina */
        $enPagina = collect($cedulas->items())->pluck('cedula')->all();

        $registros = Referido::query()
            ->activos()
            ->whereIn('cedula', $enPagina)
            ->with(['municipio', 'puesto:id,nombre', 'barrio:id,nombre', 'lider:id,codigo,nombre,rol,coordinador_id', 'lider.coordinador:id,codigo,nombre'])
            ->orderBy('creado_en')
            ->orderBy('id')
            ->get()
            ->groupBy('cedula');

        // Ids de los registros que quien consulta alcanza (todos, para el admin).
        $alcance = $admin ? null : Referido::query()->activos()->visiblePara($quien)->whereIn('cedula', $enPagina)->pluck('id')->flip();

        return $cedulas->through(fn (stdClass $fila): array => $this->grupo((string) $fila->cedula, $registros->get($fila->cedula, collect()), $alcance));
    }

    /** Personas con cruce que ve quien consulta: el "{n} persona(s) con cruce" (RF-DUP-01, RF-INF-06). */
    public function contar(Usuario $quien): int
    {
        return $this->cedulas($quien)->getCountForPagination();
    }

    /**
     * Cédulas con cruce y al menos un registro en el alcance. El alcance (RN-02: los líderes que ve,
     * RN-03) se mira en el mismo recorrido de la agrupación, más rápido que filtrar antes por las
     * cédulas visibles.
     */
    private function cedulas(Usuario $quien): QueryBuilder
    {
        $admin = $quien->rol === Rol::Admin;

        return Referido::query()->toBase()
            ->select('referidos.cedula')
            ->where('referidos.estado', EstadoReferido::Activo->value)
            ->when(! $admin, fn ($q) => $q->leftJoinSub(Usuario::query()->visiblePara($quien)->select('id'), 'alcance', 'alcance.id', '=', 'referidos.lider_id'))
            ->groupBy('referidos.cedula')
            ->havingRaw('count(*) > 1')
            ->when(! $admin, fn ($q) => $q->havingRaw('count(alcance.id) > 0'));
    }

    /**
     * @param  Collection<int, Referido>  $registros
     * @param  Collection<int, int>|null  $alcance
     * @return array<string, mixed>
     */
    private function grupo(string $cedula, Collection $registros, ?Collection $alcance): array
    {
        $filas = $registros->map(fn (Referido $referido): array => [
            'id' => $referido->id,
            'nombre_completo' => $referido->nombre_completo,
            'telefono' => $referido->telefono,
            'municipio' => $referido->municipio_nombre,
            'puesto' => $referido->puesto_nombre,
            'mesa' => $referido->mesa,
            'barrio' => $referido->barrio?->nombre,
            'creado' => $referido->creado_en->toIso8601String(),
            'lider' => [
                'id' => $referido->lider->id,
                'codigo' => $referido->lider->codigo,
                'nombre' => $referido->lider->nombre,
                'rol' => $referido->lider->rol->value,
            ],
            'coordinador' => $this->coordinadorDe($referido->lider),
            'en_alcance' => $alcance === null || $alcance->has($referido->id),
        ])->values();

        return [
            'cedula' => $cedula,
            'nombre' => $filas->first()['nombre_completo'] ?? '',
            'puede_resolver' => $filas->every(fn (array $fila): bool => $fila['en_alcance']),
            'registros' => $filas->all(),
        ];
    }

    /**
     * El coordinador asignado al líder; si el líder es coordinador, él mismo.
     *
     * @return array{codigo: string, nombre: string}|null
     */
    private function coordinadorDe(Usuario $lider): ?array
    {
        $coordinador = $lider->rol === Rol::Coordinador ? $lider : $lider->coordinador;

        return $coordinador === null ? null : ['codigo' => $coordinador->codigo, 'nombre' => $coordinador->nombre];
    }
}
