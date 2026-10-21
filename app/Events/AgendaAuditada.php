<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Acción de la agenda (RF-AGE): agenda_creado, agenda_editado, agenda_reprogramado,
 * agenda_realizado, agenda_cancelado, agenda_ajustes, agenda_recordatorio (sin usuario) o
 * agenda_exportada. Lo audita App\Listeners\AuditarAgenda.
 */
final class AgendaAuditada
{
    use Dispatchable;

    public function __construct(
        public readonly ?Usuario $por,
        public readonly string $accion,
        public readonly string $detalle,
    ) {}
}
