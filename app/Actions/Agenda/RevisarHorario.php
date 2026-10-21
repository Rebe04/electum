<?php

declare(strict_types=1);

namespace App\Actions\Agenda;

use App\Models\AgendaEvento;
use App\Support\FechaLocal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Reglas del horario al programar o reprogramar (RF-AGE-03, RF-AGE-04): nunca en el pasado y, si se
 * cruza con otro evento pendiente, se pide confirmar (aviso, no bloqueo).
 */
final class RevisarHorario
{
    public function handle(CarbonImmutable $inicio, ?CarbonImmutable $fin, bool $confirmaCruce, ?int $sinEvento = null): void
    {
        if ($inicio->isPast()) {
            throw ValidationException::withMessages(['hora_inicio' => __('agenda.en_el_pasado')]);
        }

        if ($confirmaCruce) {
            return;
        }

        $finEfectivo = $fin ?? $inicio->addMinutes(AgendaEvento::MINUTOS_SIN_FIN);
        $cruce = AgendaEvento::query()->pendientes()
            ->when($sinEvento !== null, fn ($q) => $q->whereKeyNot($sinEvento))
            ->where('inicio', '<', $finEfectivo)
            ->whereRaw("coalesce(fin, inicio + interval '".AgendaEvento::MINUTOS_SIN_FIN." minutes') > ?", [$inicio])
            ->orderBy('inicio')
            ->first();

        if ($cruce !== null) {
            $hora = fn (CarbonImmutable $t): string => $t->setTimezone(FechaLocal::zona())->format('H:i');

            throw ValidationException::withMessages(['confirmar_cruce' => __('agenda.cruce', [
                'titulo' => $cruce->titulo, 'desde' => $hora($cruce->inicio), 'hasta' => $hora($cruce->finEfectivo()),
            ])]);
        }
    }
}
