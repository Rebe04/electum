<?php

declare(strict_types=1);

namespace App\Actions\Agenda;

use App\Enums\EstadoEvento;
use App\Events\AgendaAuditada;
use App\Models\AgendaEvento;
use App\Models\Usuario;
use App\Support\FechaLocal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reprogramar (RF-AGE-04): nueva fecha y hora; queda reprogramada, suma una reprogramación (historial
 * de "seriedad") y el recordatorio se vuelve a enviar con la hora nueva.
 */
final class ReprogramarEvento
{
    public function __construct(
        private readonly RevisarHorario $revisar,
        private readonly BloquearEventoPendiente $bloquear,
    ) {}

    /** @param  array{inicio: CarbonImmutable, fin: CarbonImmutable|null}  $horario */
    public function handle(Usuario $quien, AgendaEvento $evento, array $horario, bool $confirmaCruce): void
    {
        DB::transaction(function () use ($quien, $evento, $horario, $confirmaCruce): void {
            $evento = $this->bloquear->handle($evento);
            $this->revisar->handle($horario['inicio'], $horario['fin'], $confirmaCruce, $evento->id);
            $local = fn (CarbonImmutable $t): string => $t->setTimezone(FechaLocal::zona())->format('Y-m-d H:i');
            $antes = $local($evento->inicio);

            $evento->forceFill([
                ...$horario,
                'estado' => EstadoEvento::Reprogramada,
                'reprogramaciones' => $evento->reprogramaciones + 1,
                'recordatorio_enviado_en' => null,
            ])->save();

            AgendaAuditada::dispatch($quien, 'agenda_reprogramado', __('agenda.auditoria.reprogramado', [
                'titulo' => $evento->titulo, 'antes' => $antes, 'despues' => $local($evento->inicio),
            ]));
        });
    }
}
