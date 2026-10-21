<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\AlmacenAuditado;
use App\Models\Auditoria;

/** Auditoría del almacén (RF-ALM, RF-AUD-02). */
final class AuditarAlmacen
{
    public function handleAlmacenAuditado(AlmacenAuditado $event): void
    {
        Auditoria::registrar($event->por, $event->accion, $event->detalle);
    }
}
