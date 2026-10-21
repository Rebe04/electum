<?php

declare(strict_types=1);

namespace App\Actions\Agenda;

use App\Enums\Rol;
use App\Events\AgendaAuditada;
use App\Mail\RecordatorioEvento;
use App\Models\AgendaEvento;
use App\Models\Ajuste;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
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
            ->pluck('id');

        foreach ($ids as $id) {
            $avisados += DB::transaction(function () use ($id): int {
                // Otra ejecución pudo tomarlo: se salta sin esperar.
                $evento = AgendaEvento::query()->whereKey($id)->whereNull('recordatorio_enviado_en')->lock('for update skip locked')->first();

                if ($evento === null) {
                    return 0;
                }

                $evento->load('responsable');
                $enviados = 0;
                $destinatarios = $this->destinatarios();

                foreach ($destinatarios as $correo) {
                    try {
                        Mail::to($correo)->send(new RecordatorioEvento($evento));
                        $enviados++;
                    } catch (Throwable $e) {
                        Log::warning('No se pudo enviar el recordatorio de la agenda.', ['evento' => $evento->id, 'error' => $e->getMessage()]);
                    }
                }

                if ($destinatarios !== [] && $enviados === 0) {
                    return 0;
                }

                $evento->forceFill(['recordatorio_enviado_en' => now()])->save();

                if ($enviados > 0) {
                    AgendaAuditada::dispatch(null, 'agenda_recordatorio', __('agenda.auditoria.recordatorio', ['titulo' => $evento->titulo, 'n' => $enviados]));
                }

                return 1;
            });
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
