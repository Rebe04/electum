<?php

declare(strict_types=1);

namespace App\Actions\Agenda;

use App\Models\AgendaEvento;

/** El evento bloqueado para cambiarlo, y todavía pendiente (RF-AGE-04, RF-AGE-05). */
final class BloquearEventoPendiente
{
    public function handle(AgendaEvento $evento): AgendaEvento
    {
        $bloqueado = AgendaEvento::query()->lockForUpdate()->findOrFail($evento->id);
        GuardarEvento::exigirPendiente($bloqueado);

        return $bloqueado;
    }
}
