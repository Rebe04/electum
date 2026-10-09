<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Normalización de datos de formulario e importación (RN-06, RN-07, RF-IMP).
 */
final class Normalizador
{
    /** Espacios de cualquier tipo (incluye espacio duro) y U+FEFF. */
    private const ESPACIOS = '\s\x{FEFF}';

    /** Texto escalar como cadena; null y valores no escalares ⇒ cadena vacía. */
    public static function cadena(mixed $valor): string
    {
        return match (true) {
            $valor === null => '',
            is_bool($valor) => $valor ? 'true' : 'false',
            is_scalar($valor) => (string) $valor,
            default => '',
        };
    }

    /** Cédula lista para guardar: sin separadores ni ceros a la izquierda (RN-06). */
    public static function cedula(mixed $valor): string
    {
        $limpia = (string) preg_replace('/['.self::ESPACIOS.'.,-]/u', '', self::cadena($valor));

        return (string) preg_replace('/^0+(?=\d)/', '', $limpia);
    }

    /** Teléfono sin `espacios ( ) . + -` y sin el indicativo 57 (RN-07). Vacío ⇒ null. */
    public static function telefono(mixed $valor): ?string
    {
        $limpio = (string) preg_replace('/['.self::ESPACIOS.'().+-]/u', '', self::cadena($valor));
        $limpio = (string) preg_replace('/^57(?=\d{10}$)/', '', $limpio);

        return $limpio === '' ? null : $limpio;
    }

    /**
     * Nombre de usuario para comparar y para las claves del limitador de ingreso:
     * sin espacios sobrantes y en minúsculas (la base compara contra lower(usuario)).
     */
    public static function usuario(string $usuario): string
    {
        return Str::lower(Str::squish($usuario));
    }

    /** Texto comparable para encabezados de la importación: sin tildes ni signos, en minúsculas. */
    public static function encabezado(mixed $valor): string
    {
        return Str::of(self::cadena($valor))
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->squish()
            ->toString();
    }
}
