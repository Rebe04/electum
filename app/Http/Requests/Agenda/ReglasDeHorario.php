<?php

declare(strict_types=1);

namespace App\Http\Requests\Agenda;

use App\Support\FechaLocal;
use Carbon\CarbonImmutable;

/**
 * Fecha, hora de inicio y hora de fin opcional de un evento (RF-AGE-03, RF-AGE-04), en hora
 * local; el fin es el mismo día y después del inicio. Nunca en el pasado.
 */
trait ReglasDeHorario
{
    /** @return array<string, array<int, string>> */
    protected function reglasHorario(): array
    {
        return [
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'hora_fin' => ['nullable', 'date_format:H:i', 'after:hora_inicio'],
        ];
    }

    /** @return array<string, string> */
    protected function mensajesHorario(): array
    {
        return ['hora_fin.after' => __('agenda.fin_mismo_dia')];
    }

    /** @return array{inicio: CarbonImmutable, fin: CarbonImmutable|null} en UTC */
    public function horario(): array
    {
        $fecha = (string) $this->validated('fecha');
        $en = fn (string $hora): CarbonImmutable => CarbonImmutable::createFromFormat('Y-m-d H:i', "{$fecha} {$hora}", FechaLocal::zona())->utc();
        $fin = $this->validated('hora_fin');

        return ['inicio' => $en((string) $this->validated('hora_inicio')), 'fin' => is_string($fin) ? $en($fin) : null];
    }
}
