<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Orden alfabético español (Á junto a A, Ñ después de N). La base usa la colación C.UTF-8,
 * que ordena por código; la colación ICU `es-x-icu` viene con PostgreSQL de Ubuntu (doc 09).
 */
final class Colacion
{
    public const string ES = 'es-x-icu';

    /**
     * Expresión para `orderByRaw`; la columna es un nombre fijo del código, nunca entrada del usuario.
     *
     * @param  literal-string  $columna
     * @return literal-string
     */
    public static function es(string $columna): string
    {
        return $columna.' collate "'.self::ES.'"';
    }

    /**
     * Orden alfabético en español sin distinguir mayúsculas ("escuela" y "Escuela" empatan y decide
     * la siguiente clave). Para `orderByRaw`; la columna es una expresión fija del código.
     *
     * @param  literal-string  $columna
     * @return literal-string
     */
    public static function sinMayusculas(string $columna): string
    {
        return self::es('lower('.$columna.')');
    }
}
