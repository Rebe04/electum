<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\TipoMovimiento;
use Illuminate\Support\Facades\DB;

/**
 * Lo que una persona tiene en su poder (RF-ALM-05, RF-ALM-06): por insumo, lo entregado menos lo
 * devuelto a su cédula, sin anulados. Solo los insumos con algo en su poder.
 */
final class Tenencias
{
    /** @return array<int, int> insumo => cantidad */
    public function de(string $cedula): array
    {
        return DB::table('movimiento_lineas as l')
            ->join('movimientos_almacen as m', 'm.id', '=', 'l.movimiento_id')
            ->where('m.cedula', $cedula)
            ->whereNull('m.anulado_en')
            ->whereIn('m.tipo', [TipoMovimiento::Entrega->value, TipoMovimiento::Devolucion->value])
            ->groupBy('l.insumo_id')
            ->havingRaw('sum(case when m.tipo = ? then l.cantidad else -l.cantidad end) > 0', [TipoMovimiento::Entrega->value])
            ->selectRaw('l.insumo_id, sum(case when m.tipo = ? then l.cantidad else -l.cantidad end) as cantidad', [TipoMovimiento::Entrega->value])
            ->pluck('cantidad', 'insumo_id')
            ->map(fn (mixed $n): int => (int) $n)
            ->all();
    }

    /** @return list<array{insumo_id: int, nombre: string, unidad: string, cantidad: int, activo: bool}> */
    public function paraPantalla(string $cedula): array
    {
        $tenencias = $this->de($cedula);

        if ($tenencias === []) {
            return [];
        }

        return array_values(DB::table('insumos')->whereIn('id', array_keys($tenencias))
            ->orderByRaw('lower(nombre)')->get(['id', 'nombre', 'unidad', 'activo'])
            ->map(fn (object $i): array => [
                'insumo_id' => (int) $i->id,
                'nombre' => (string) $i->nombre,
                'unidad' => (string) $i->unidad,
                'cantidad' => $tenencias[(int) $i->id],
                'activo' => (bool) $i->activo,
            ])
            ->all());
    }
}
