<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Acción del almacén (RF-ALM): insumo_creado, insumo_editado, almacen_entrada, almacen_entrega,
 * almacen_devolucion, almacen_anulacion, almacen_cedula, almacen_recibido o almacen_exportado.
 * Lo audita App\Listeners\AuditarAlmacen.
 */
final class AlmacenAuditado
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly string $accion,
        public readonly string $detalle,
    ) {}
}
