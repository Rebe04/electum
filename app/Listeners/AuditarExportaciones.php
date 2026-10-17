<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ExportacionGenerada;
use App\Models\Auditoria;

/** Auditoría de cada descarga de Excel (RF-INF-04, RF-AUD-02). */
final class AuditarExportaciones
{
    public function handleExportacionGenerada(ExportacionGenerada $event): void
    {
        Auditoria::registrar($event->usuario, 'exportacion', $event->detalle);
    }
}
