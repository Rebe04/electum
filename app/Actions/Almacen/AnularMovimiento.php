<?php

declare(strict_types=1);

namespace App\Actions\Almacen;

use App\Enums\TipoMovimiento;
use App\Events\AlmacenAuditado;
use App\Models\MovimientoAlmacen;
use App\Models\Usuario;
use App\Queries\Tenencias;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anula un movimiento (RF-ALM-07): revierte la existencia y lo marca con su motivo; nunca se borra
 * ni se restaura. No anula si la bodega quedaría en negativo ni si la persona quedaría con más
 * devuelto que recibido. Mismos bloqueos que RegistrarMovimiento.
 */
final class AnularMovimiento
{
    public function __construct(private readonly Tenencias $tenencias) {}

    public function handle(Usuario $quien, MovimientoAlmacen $movimiento, string $motivo): void
    {
        DB::transaction(function () use ($quien, $movimiento, $motivo): void {
            /** @var MovimientoAlmacen $movimiento */
            $movimiento = MovimientoAlmacen::query()->with('lineas')->lockForUpdate()->findOrFail($movimiento->id);

            if ($movimiento->anulado()) {
                throw ValidationException::withMessages(['motivo' => __('almacen.anular.ya_anulado')]);
            }

            if ($movimiento->cedula !== null) {
                RegistrarMovimiento::bloquearCedula($movimiento->cedula);
            }

            $insumos = RegistrarMovimiento::bloquearInsumos($movimiento->lineas->map(fn ($l): int => $l->insumo_id)->all());
            $tenencias = $movimiento->tipo === TipoMovimiento::Entrega && $movimiento->cedula !== null
                ? $this->tenencias->de($movimiento->cedula) : [];

            foreach ($movimiento->lineas as $linea) {
                $insumo = $insumos[$linea->insumo_id];
                // Anular deshace el efecto: lo que sumó se resta y lo que restó se suma.
                $insumo->existencia -= $movimiento->tipo->signo() * $linea->cantidad;

                if ($insumo->existencia < 0) {
                    throw ValidationException::withMessages(['motivo' => __('almacen.anular.sin_existencia')]);
                }

                if ($movimiento->tipo === TipoMovimiento::Entrega && ($tenencias[$linea->insumo_id] ?? 0) < $linea->cantidad) {
                    throw ValidationException::withMessages(['motivo' => __('almacen.anular.devoluciones_primero')]);
                }
            }

            $insumos->each->save();
            $movimiento->forceFill(['anulado_en' => now(), 'anulado_por' => $quien->id, 'motivo_anulacion' => $motivo])->save();

            AlmacenAuditado::dispatch($quien, 'almacen_anulacion', __('almacen.auditoria.anulacion', [
                'tipo' => $movimiento->tipo->etiqueta(), 'id' => $movimiento->id, 'motivo' => $motivo,
            ]));
        });
    }
}
