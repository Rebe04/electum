<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\AgendaAuditada;
use App\Models\Auditoria;

/** Auditoría de la agenda (RF-AGE, RF-AUD-02). */
final class AuditarAgenda
{
    public function handleAgendaAuditada(AgendaAuditada $event): void
    {
        Auditoria::registrar($event->por, $event->accion, $event->detalle);
    }
}
