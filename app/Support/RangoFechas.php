<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Filtros "Desde"/"Hasta" (AAAA-MM-DD local): "Hasta" anterior a "Desde" no filtra, es un error en
 * el campo Hasta con el mismo texto que la regla `after_or_equal` (lang/es/validation.php).
 */
final class RangoFechas
{
    /** @throws ValidationException */
    public static function exigirOrden(?string $desde, ?string $hasta): void
    {
        if ($desde !== null && $hasta !== null && $hasta < $desde) {
            throw ValidationException::withMessages(['hasta' => __('validation.custom.hasta.after_or_equal')]);
        }
    }
}
