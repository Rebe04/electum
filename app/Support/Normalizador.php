<?php

declare(strict_types=1);

namespace App\Support;

use Normalizer;

/**
 * Normalización de datos de formulario e importación, idéntica al legado
 * (legacy/referenciados-app/server/util.js:84-112 y routes/importar.js:12).
 */
final class Normalizador
{
    /** Lo que `\s` reconoce en JavaScript (incluye espacio duro y U+FEFF). */
    public const ESPACIOS = '\s\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

    /** Equivalente de `String(v ?? '')` en JavaScript. */
    public static function cadena(mixed $valor): string
    {
        return match (true) {
            $valor === null => '',
            is_bool($valor) => $valor ? 'true' : 'false',
            is_scalar($valor) => (string) $valor,
            default => '',
        };
    }

    /** Espacios consecutivos → uno y recorte (util.js:85). Vacío ⇒ null. */
    public static function texto(mixed $valor): ?string
    {
        $texto = trim((string) preg_replace('/['.self::ESPACIOS.']+/u', ' ', self::cadena($valor)), ' ');

        return $texto === '' ? null : $texto;
    }

    /** Quita espacios, puntos, comas y guiones (util.js:96), sin validar. */
    public static function limpiarCedula(mixed $valor): string
    {
        return (string) preg_replace('/['.self::ESPACIOS.'.,-]/u', '', self::cadena($valor));
    }

    /** Cédula lista para guardar: sin separadores ni ceros a la izquierda (RN-06). */
    public static function cedula(mixed $valor): string
    {
        return (string) preg_replace('/^0+(?=\d)/', '', self::limpiarCedula($valor));
    }

    /** Teléfono sin `espacios ( ) . + -` y sin el indicativo 57 (RN-07). Vacío ⇒ null. */
    public static function telefono(mixed $valor): ?string
    {
        $limpio = (string) preg_replace('/['.self::ESPACIOS.'().+-]/u', '', self::cadena($valor));
        $limpio = (string) preg_replace('/^57(?=\d{10}$)/', '', $limpio);

        return $limpio === '' ? null : $limpio;
    }

    /** Texto comparable para encabezados y nombres de la importación (importar.js:12). */
    public static function norm(mixed $valor): string
    {
        $texto = Normalizer::normalize(self::cadena($valor), Normalizer::FORM_D);
        $texto = (string) preg_replace('/[\x{0300}-\x{036F}]/u', '', $texto === false ? '' : $texto);
        $texto = (string) preg_replace('/[^a-z0-9ñ ]+/u', ' ', mb_strtolower($texto));

        return trim((string) preg_replace('/['.self::ESPACIOS.']+/u', ' ', $texto));
    }
}
