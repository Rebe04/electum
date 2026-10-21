<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Agenda\EnviarRecordatorios;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** RF-AGE-07: lo corre el programador cada minuto (routes/console.php). */
#[Signature('agenda:recordatorios')]
#[Description('Envía los recordatorios por correo de los eventos de la agenda que están por empezar')]
final class AgendaRecordatorios extends Command
{
    public function handle(EnviarRecordatorios $enviar): int
    {
        $avisados = $enviar->handle();

        if ($avisados > 0) {
            $this->info("{$avisados} evento(s) avisados.");
        }

        return self::SUCCESS;
    }
}
