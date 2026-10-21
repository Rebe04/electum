<?php

declare(strict_types=1);

namespace App\Actions\Agenda;

use App\Enums\EstadoEvento;
use App\Events\AgendaAuditada;
use App\Models\AgendaEvento;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/** Cancelar un evento pendiente con su motivo (RF-AGE-05); no envía recordatorio y es final. */
final class CancelarEvento
{
    public function __construct(private readonly BloquearEventoPendiente $bloquear) {}

    public function handle(Usuario $quien, AgendaEvento $evento, string $motivo): void
    {
        DB::transaction(function () use ($quien, $evento, $motivo): void {
            $evento = $this->bloquear->handle($evento);
            $evento->forceFill(['estado' => EstadoEvento::Cancelada, 'motivo_cancelacion' => $motivo])->save();
            AgendaAuditada::dispatch($quien, 'agenda_cancelado', __('agenda.auditoria.cancelado', ['titulo' => $evento->titulo, 'motivo' => $motivo]));
        });
    }
}
