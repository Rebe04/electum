<?php

declare(strict_types=1);

namespace App\Actions\Agenda;

use App\Events\AgendaAuditada;
use App\Models\AgendaEvento;
use App\Models\Usuario;
use App\Support\FechaLocal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Programar un evento nuevo o editar uno pendiente (RF-AGE-03). Editar no mueve la fecha
 * (RF-AGE-04). Auditan `agenda_creado` y `agenda_editado`.
 */
final class GuardarEvento
{
    public function __construct(private readonly RevisarHorario $revisar) {}

    /**
     * @param  array<string, mixed>  $datos
     * @param  array{inicio: CarbonImmutable, fin: CarbonImmutable|null}|null  $horario  solo al crear
     */
    public function handle(Usuario $quien, ?AgendaEvento $evento, array $datos, ?array $horario, bool $confirmaCruce): AgendaEvento
    {
        if ($evento === null) {
            if ($horario === null) {
                throw new \LogicException('Un evento nuevo necesita su horario.');
            }

            $this->revisar->handle($horario['inicio'], $horario['fin'], $confirmaCruce);
            $evento = AgendaEvento::query()->create([...$datos, ...$horario, 'creado_por' => $quien->id]);
            AgendaAuditada::dispatch($quien, 'agenda_creado', __('agenda.auditoria.creado', [
                'titulo' => $evento->titulo, 'fecha' => $evento->inicio->setTimezone(FechaLocal::zona())->format('Y-m-d H:i'),
            ]));

            return $evento;
        }

        self::exigirPendiente($evento);
        $evento->fill($datos)->save();
        AgendaAuditada::dispatch($quien, 'agenda_editado', $evento->titulo);

        return $evento;
    }

    /** Realizados y cancelados son finales (RF-AGE-05). */
    public static function exigirPendiente(AgendaEvento $evento): void
    {
        if (! $evento->estado->pendiente()) {
            throw ValidationException::withMessages(['estado' => __('agenda.no_pendiente', ['estado' => mb_strtolower($evento->estado->etiqueta())])]);
        }
    }
}
