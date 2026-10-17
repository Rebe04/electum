<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Búsqueda de texto en listados: lo que escribe la persona se busca literal.
 */
final class Busqueda
{
    /** Patrón LIKE "contiene" con `\`, `%` y `_` escapados (PostgreSQL usa `\` como escape). */
    public static function contiene(string $texto): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto).'%';
    }
}
