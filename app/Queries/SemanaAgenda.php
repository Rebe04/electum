<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\AgendaEvento;
use App\Support\FechaLocal;
use App\Support\WhatsApp;
use Carbon\CarbonImmutable;

/**
 * La semana de la agenda (RF-AGE-02): de lunes a domingo en hora local, con los eventos de cada
 * día listos para la pantalla (incluido el enlace de WhatsApp, RF-AGE-06).
 */
final class SemanaAgenda
{
    /** Lunes de la semana de `$fecha` (AAAA-MM-DD local); una fecha inválida es la semana de hoy. */
    public static function lunes(mixed $fecha): CarbonImmutable
    {
        $zona = FechaLocal::zona();
        $dia = is_string($fecha) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1 && checkdate((int) substr($fecha, 5, 2), (int) substr($fecha, 8, 2), (int) substr($fecha, 0, 4))
            ? CarbonImmutable::createFromFormat('!Y-m-d', $fecha, $zona)
            : CarbonImmutable::now($zona);

        return $dia->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
    }

    /** @return list<array<string, mixed>> */
    public function eventos(CarbonImmutable $lunes): array
    {
        return array_values(AgendaEvento::query()
            ->where('inicio', '>=', $lunes->utc())
            ->where('inicio', '<', $lunes->addWeek()->utc())
            ->with('responsable:id,codigo,nombre,telefono,rol')
            ->orderBy('inicio')->orderBy('id')
            ->get()
            ->map(fn (AgendaEvento $e): array => self::paraPantalla($e))
            ->all());
    }

    /** @return array<string, mixed> */
    public static function paraPantalla(AgendaEvento $e): array
    {
        $zona = FechaLocal::zona();
        $inicio = $e->inicio->setTimezone($zona);
        $responsable = $e->responsable;

        return [
            'id' => $e->id,
            'titulo' => $e->titulo,
            'tipo' => $e->tipo->value,
            'fecha' => $inicio->toDateString(),
            'hora_inicio' => $inicio->format('H:i'),
            'hora_fin' => $e->fin?->setTimezone($zona)->format('H:i'),
            'lugar' => $e->lugar,
            'objetivo' => $e->objetivo,
            'nota' => $e->nota,
            'solicitante' => [
                'nombre' => $e->solicitante_nombre,
                'telefono' => $e->solicitante_telefono,
                'organizacion' => $e->solicitante_organizacion,
            ],
            'responsable' => $responsable === null ? null : [
                'id' => $responsable->id,
                'codigo' => $responsable->codigo,
                'nombre' => $responsable->nombre,
                'telefono' => $responsable->telefono,
            ],
            'asistentes_estimados' => $e->asistentes_estimados,
            'asistentes_reales' => $e->asistentes_reales,
            'estado' => $e->estado->value,
            'reprogramaciones' => $e->reprogramaciones,
            'prioridad' => $e->prioridad->value,
            'recordatorio_minutos' => $e->recordatorio_minutos,
            'motivo_cancelacion' => $e->motivo_cancelacion,
            'empezo' => $e->inicio->isPast(),
            'whatsapp' => $responsable === null ? null : WhatsApp::enlace($responsable->telefono, self::mensaje($e)),
        ];
    }

    /** "Hola {nombre}, le recordamos: {título}, {día} {fecha} a las {hora}, en {lugar}." */
    public static function mensaje(AgendaEvento $e): string
    {
        $inicio = $e->inicio->setTimezone(FechaLocal::zona());

        return __('agenda.whatsapp', [
            'nombre' => $e->responsable?->nombre,
            'titulo' => $e->titulo,
            // En el idioma de la app (APP_LOCALE=es): "jueves 23 de octubre".
            'fecha' => $inicio->translatedFormat('l j \\d\\e F'),
            'hora' => $inicio->format('g:i a'),
            'lugar' => $e->lugar,
        ]);
    }
}
