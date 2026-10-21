<?php

declare(strict_types=1);

namespace App\Actions\Agenda;

use App\Enums\Rol;
use App\Events\AgendaAuditada;
use App\Mail\RecordatorioEvento;
use App\Models\AgendaEvento;
use App\Models\Ajuste;
use App\Models\Usuario;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Recordatorios de la agenda (RF-AGE-07), cada minuto: los eventos pendientes cuya hora de aviso ya
 * llegó y que todavía no empiezan, una sola vez por horario, a quienes los reciben. Con el
 * interruptor de la campaña apagado no envía nada. Si ningún correo sale, se reintenta en el
 * siguiente minuto (hasta que el evento empiece).
 */
final class EnviarRecordatorios
{
    /** @return int eventos avisados */
    public function handle(): int
    {
        if (! Ajuste::recordatoriosAgenda()) {
            return 0;
        }

        $avisados = 0;
        $ids = AgendaEvento::query()->pendientes()
            ->whereNull('recordatorio_enviado_en')
            ->where('recordatorio_minutos', '>', 0)
            ->where('inicio', '>', now())
            ->whereRaw('inicio - make_interval(mins => recordatorio_minutos) <= ?', [now()])
            ->orderBy('inicio')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id);

        foreach ($ids as $id) {
            // Se reclama primero (una sola vez por horario, aunque corran dos a la vez o el proceso
            // muera después de enviar) y se envía fuera de cualquier transacción.
            $reclamado = AgendaEvento::query()->whereKey($id)->pendientes()->whereNull('recordatorio_enviado_en')
                ->update(['recordatorio_enviado_en' => now()]);

            if ($reclamado === 0) {
                continue;
            }

            $evento = AgendaEvento::query()->with('responsable')->findOrFail($id);
            $destinatarios = $this->destinatarios();
            $enviados = 0;

            foreach ($destinatarios as $correo) {
                try {
                    Mail::to($correo)->send(new RecordatorioEvento($evento));
                    $enviados++;
                } catch (Throwable $e) {
                    Log::warning('No se pudo enviar el recordatorio de la agenda.', ['evento' => $evento->id, 'error' => $e->getMessage()]);
                }
            }

            if ($destinatarios !== [] && $enviados === 0) {
                // Ningún correo salió: se reintenta en el siguiente minuto, hasta que el evento empiece.
                AgendaEvento::query()->whereKey($id)->update(['recordatorio_enviado_en' => null]);

                continue;
            }

            if ($enviados > 0) {
                AgendaAuditada::dispatch(null, 'agenda_recordatorio', __('agenda.auditoria.recordatorio', ['titulo' => $evento->titulo, 'n' => $enviados]));
            }

            $avisados++;
        }

        return $avisados;
    }

    /** @return list<string> correos de quienes reciben los recordatorios (RF-AGE-07, RF-CTA-02) */
    private function destinatarios(): array
    {
        $roles = array_values(array_map(fn (Rol $r): string => $r->value, array_filter(Rol::cases(), fn (Rol $r): bool => $r->recibeRecordatorios())));

        return array_values(Usuario::query()->activos()->whereIn('rol', $roles)->where('recibir_recordatorios', true)
            ->whereNotNull('correo')->orderBy('id')->pluck('correo')->unique()->all());
    }
}
