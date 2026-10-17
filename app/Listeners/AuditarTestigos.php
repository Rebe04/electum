<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\TestigoAuditado;
use App\Models\Auditoria;

/** Auditoría de los testigos electorales (RF-TES-04…07, RF-AUD-02). */
final class AuditarTestigos
{
    public function handleTestigoAuditado(TestigoAuditado $event): void
    {
        Auditoria::registrar($event->por, $event->accion, $event->detalle);
    }
}
