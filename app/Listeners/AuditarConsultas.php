<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ConsultaAuditada;
use App\Models\Auditoria;

/** Auditoría de las consultas de intención de voto (RF-CON, RF-AUD-02). */
final class AuditarConsultas
{
    public function handleConsultaAuditada(ConsultaAuditada $event): void
    {
        Auditoria::registrar($event->por, $event->accion, $event->detalle);
    }
}
