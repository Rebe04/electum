<?php

declare(strict_types=1);

namespace App\Support\Respaldos;

/**
 * RF-SIS-05: cuándo corre el respaldo cada `RESPALDO_CADA_HORAS` (hora de Colombia). Menos de 24
 * horas: a la hora en punto cada tantas horas; 24 o más: a las 02:00 cada tantos días completos,
 * hasta 28 (el día del mes llega a 31).
 */
final class Programacion
{
    private const int DIAS_MAXIMO = 28;

    public static function cron(int $horas): string
    {
        if ($horas < 24) {
            return sprintf('0 */%d * * *', max(1, $horas));
        }

        $dias = self::dias($horas);

        return $dias === 1 ? '0 2 * * *' : sprintf('0 2 */%d * *', $dias);
    }

    /** Días tras los que el último respaldo se da por viejo: el período más un día de gracia. */
    public static function antiguedadMaxima(int $horas): int
    {
        return self::dias($horas) + 1;
    }

    /** Minutos que dura el bloqueo contra respaldos simultáneos: uno interrumpido salta como mucho un turno. */
    public static function bloqueo(int $horas): int
    {
        return min(max(1, $horas), 24) * 60;
    }

    private static function dias(int $horas): int
    {
        return min(max(1, intdiv($horas, 24)), self::DIAS_MAXIMO);
    }
}
