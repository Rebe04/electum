<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\CruceResuelto;
use App\Models\Auditoria;

/**
 * Auditoría de la resolución de cruces (RF-DUP-02): una sola entrada con los registros descartados,
 * sin una entrada `descarte` por cada uno.
 */
final class AuditarDuplicados
{
    public function handleCruceResuelto(CruceResuelto $event): void
    {
        $descartados = implode(', ', array_map(fn (int $id): string => "referido #{$id}", $event->descartados));

        Auditoria::registrar($event->usuario, 'cruce_resuelto', "cédula {$event->cedula}: {$event->motivo}; descartados: {$descartados}");
    }
}
