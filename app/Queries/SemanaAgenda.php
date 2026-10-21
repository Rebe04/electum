<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\AgendaEvento;
use App\Support\FechaLocal;
use App\Support\WhatsApp;
use Carbon\CarbonImmutable;

/**
 * La semana y el mes de la agenda (RF-AGE-02): de lunes a domingo en hora local, con los eventos
 * de cada día listos para la pantalla (incluido el enlace de WhatsApp, RF-AGE-06).
 */
final class SemanaAgenda
{
    /** Lunes de la semana de `$fecha` (AAAA-MM-DD local); una fecha inválida es la semana de hoy. */
    public static function lunes(mixed $fecha): CarbonImmutable
    {
        return self::dia($fecha)->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
    }

    /**
     * Primer día del mes `$mes` (AAAA-MM); sin él o inválido, el mes de `$fecha` (como en
     * `lunes()`) o el de hoy.
     */
    public static function mes(mixed $mes, mixed $fecha): CarbonImmutable
    {
        $valido = is_string($mes) && preg_match('/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', $mes) === 1;

        return ($valido ? CarbonImmutable::createFromFormat('!Y-m', $mes, FechaLocal::zona()) : self::dia($fecha))->startOfMonth();
    }

    /** @return list<array<string, mixed>> */
    public function eventos(CarbonImmutable $lunes): array
    {
        return $this->entre($lunes, $lunes->addWeek());
    }

    /**
     * El mes con las semanas completas que lo cubren, de lunes a domingo (la cuadrícula del mes y
     * los puntos del celular).
     *
     * @return array{mes: string, desde: string, hasta: string, eventos: list<array<string, mixed>>}
     */
    public function calendario(CarbonImmutable $primero): array
    {
        $desde = $primero->startOfWeek(CarbonImmutable::MONDAY);
        $hasta = $primero->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();

        return [
            'mes' => $primero->format('Y-m'),
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'eventos' => $this->entre($desde, $hasta->addDay()),
        ];
    }

    /** Fecha local AAAA-MM-DD válida, o hoy. */
    private static function dia(mixed $fecha): CarbonImmutable
    {
        $zona = FechaLocal::zona();

        return is_string($fecha) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1 && checkdate((int) substr($fecha, 5, 2), (int) substr($fecha, 8, 2), (int) substr($fecha, 0, 4))
            ? CarbonImmutable::createFromFormat('!Y-m-d', $fecha, $zona)
            : CarbonImmutable::now($zona)->startOfDay();
    }

    /**
     * Eventos con inicio en [`$desde`, `$hasta`), dos medianoches locales.
     *
     * @return list<array<string, mixed>>
     */
    private function entre(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        return array_values(AgendaEvento::query()
            ->where('inicio', '>=', $desde->utc())
            ->where('inicio', '<', $hasta->utc())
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
