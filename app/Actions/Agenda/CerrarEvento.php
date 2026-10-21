<?php

declare(strict_types=1);

namespace App\Actions\Agenda;

use App\Enums\EstadoEvento;
use App\Events\AgendaAuditada;
use App\Models\AgendaEvento;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Marcar realizado un evento que ya empezó, con los asistentes reales (RF-AGE-05). */
final class CerrarEvento
{
    public function __construct(private readonly BloquearEventoPendiente $bloquear) {}

    public function handle(Usuario $quien, AgendaEvento $evento, int $asistentes): void
    {
        DB::transaction(function () use ($quien, $evento, $asistentes): void {
            $evento = $this->bloquear->handle($evento);

            if ($evento->inicio->isFuture()) {
                throw ValidationException::withMessages(['asistentes_reales' => __('agenda.aun_no_empieza')]);
            }

            $evento->forceFill(['estado' => EstadoEvento::Realizada, 'asistentes_reales' => $asistentes])->save();
            AgendaAuditada::dispatch($quien, 'agenda_realizado', __('agenda.auditoria.realizado', ['titulo' => $evento->titulo, 'n' => $asistentes]));
        });
    }
}
