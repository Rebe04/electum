<?php

declare(strict_types=1);

namespace App\Support\Respaldos;

/**
 * RF-SIS-05: expresión cron (hora de Colombia) del respaldo cada `RESPALDO_CADA_HORAS`. Menos de
 * 24 horas: a la hora en punto cada tantas horas; 24 o más: a las 02:00 cada tantos días completos.
 */
final class Programacion
{
    public const string ZONA = 'America/Bogota';

    public static function cron(int $horas): string
    {
        if ($horas < 24) {
            return sprintf('0 */%d * * *', max(1, $horas));
        }

        $dias = intdiv($horas, 24);

        return $dias === 1 ? '0 2 * * *' : sprintf('0 2 */%d * *', $dias);
    }
}
