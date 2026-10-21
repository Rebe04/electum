<?php

declare(strict_types=1);

namespace App\Actions\Almacen;

use App\Events\AlmacenAuditado;
use App\Models\MovimientoAlmacen;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/** Quien recibió confirma una entrega a su nombre (RF-ALM-09); no se deshace. */
final class ConfirmarRecibido
{
    public function handle(Usuario $quien, MovimientoAlmacen $movimiento): void
    {
        DB::transaction(function () use ($quien, $movimiento): void {
            // Un doble toque no confirma ni audita dos veces; tampoco una entrega anulada mientras tanto.
            $movimiento = MovimientoAlmacen::query()->whereKey($movimiento->id)
                ->whereNull('confirmado_en')->whereNull('anulado_en')->lockForUpdate()->firstOrFail();
            $movimiento->forceFill(['confirmado_en' => now()])->save();

            AlmacenAuditado::dispatch($quien, 'almacen_recibido', __('almacen.auditoria.recibido', [
                'tipo' => $movimiento->tipo->etiqueta(), 'id' => $movimiento->id,
            ]));
        });
    }
}
