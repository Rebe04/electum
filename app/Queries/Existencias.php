<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\TipoMovimiento;
use App\Models\Insumo;
use Illuminate\Support\Facades\DB;

/**
 * Existencias del almacén (RF-ALM-02): cada insumo con su existencia, su estado de alerta y lo
 * entregado (entregas − devoluciones, sin anuladas); las cifras de la bodega.
 *
 * @phpstan-type FilaExistencia array{id: int, nombre: string, unidad: string, existencia: int, minimo_alerta: int, activo: bool, entregadas: int, estado: 'agotado'|'pocas'|'normal'}
 */
final class Existencias
{
    /**
     * Activos y, al final, los inactivos que aún tienen existencia.
     *
     * @return list<FilaExistencia>
     */
    public function filas(bool $todos = false): array
    {
        $entregadas = $this->entregadas();

        return array_values(Insumo::query()
            ->when(! $todos, fn ($q) => $q->where(fn ($q) => $q->where('activo', true)->orWhere('existencia', '>', 0)))
            ->orderByDesc('activo')
            ->alfabetico()
            ->get()
            ->map(fn (Insumo $insumo): array => [
                'id' => $insumo->id,
                'nombre' => $insumo->nombre,
                'unidad' => $insumo->unidad,
                'existencia' => $insumo->existencia,
                'minimo_alerta' => $insumo->minimo_alerta,
                'activo' => $insumo->activo,
                'entregadas' => $entregadas[$insumo->id] ?? 0,
                'estado' => match (true) {
                    $insumo->agotado() => 'agotado',
                    $insumo->porAgotarse() => 'pocas',
                    default => 'normal',
                },
            ])
            ->all());
    }

    /**
     * @param  list<FilaExistencia>  $filas
     * @return array{insumos: int, unidades: int, por_agotarse: int}
     */
    public function cifras(array $filas): array
    {
        $activos = array_filter($filas, fn (array $f): bool => $f['activo']);

        return [
            'insumos' => count($activos),
            'unidades' => array_sum(array_column($activos, 'existencia')),
            'por_agotarse' => count(array_filter($activos, fn (array $f): bool => $f['estado'] !== 'normal')),
        ];
    }

    /** @return array<int, int> insumo => entregadas netas */
    private function entregadas(): array
    {
        return DB::table('movimiento_lineas as l')
            ->join('movimientos_almacen as m', 'm.id', '=', 'l.movimiento_id')
            ->whereNull('m.anulado_en')
            ->whereIn('m.tipo', [TipoMovimiento::Entrega->value, TipoMovimiento::Devolucion->value])
            ->groupBy('l.insumo_id')
            ->selectRaw('l.insumo_id, sum(case when m.tipo = ? then l.cantidad else -l.cantidad end) as entregadas', [TipoMovimiento::Entrega->value])
            ->pluck('entregadas', 'insumo_id')
            ->map(fn (mixed $n): int => (int) $n)
            ->all();
    }
}
