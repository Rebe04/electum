<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ReporteMesaEnviado;
use App\Models\Auditoria;

/** Auditoría del Día E (RF-DIA-04, RF-AUD-02 con MEJORA-01). */
final class AuditarDiaE
{
    public function handleReporteMesaEnviado(ReporteMesaEnviado $event): void
    {
        $reporte = $event->reporte;

        Auditoria::registrar(
            $event->por,
            $event->corregido ? 'e14_corregido' : 'e14_reportado',
            __('dia.detalle', ['puesto' => $reporte->puesto->nombre, 'mesa' => $reporte->mesa]),
        );
    }
}
