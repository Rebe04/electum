<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Las fechas se guardan en UTC y se muestran en la hora de Colombia (RN-10, ADR-12).
 */
final class FechaLocal
{
    public static function zona(): string
    {
        $zona = config('campana.zona_horaria');

        return is_string($zona) ? $zona : 'America/Bogota';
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
