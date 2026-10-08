<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Las fechas se guardan en UTC y se muestran en la hora de Colombia (RN-10, ADR-12).
 * Reemplaza `local()` / DESFASE_HORAS de legacy/referenciados-app/server/db.js:107.
 */
final class FechaLocal
{
    public const FORMATO = 'Y-m-d H:i:s';

    public static function zona(): string
    {
        $zona = config('campana.zona_horaria');

        return is_string($zona) ? $zona : 'America/Bogota';
    }

    /** "AAAA-MM-DD HH:MM:SS" en hora local, o null. */
    public static function formato(?DateTimeInterface $fecha): ?string
    {
        return $fecha === null
            ? null
            : CarbonImmutable::instance($fecha)->setTimezone(self::zona())->format(self::FORMATO);
    }

    /** Fecha local de hoy, "AAAA-MM-DD". */
    public static function hoy(): string
    {
        return CarbonImmutable::now(self::zona())->toDateString();
    }

    /** Expresión SQL de la columna timestamptz en hora local (PostgreSQL). */
    public static function sql(string $columna): string
    {
        return "({$columna} AT TIME ZONE '".self::zonaSql()."')";
    }

    /** Expresión SQL del día local de la columna. */
    public static function diaSql(string $columna): string
    {
        return '('.self::sql($columna).')::date';
    }

    private static function zonaSql(): string
    {
        return str_replace("'", "''", self::zona());
    }
}
