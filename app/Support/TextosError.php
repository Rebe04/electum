<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Lang;

/**
 * Título y descripción de la página de error (lang/es/errores.php): los del estado si los
 * tiene; si no, los genéricos de su familia (4xx o 5xx).
 */
final class TextosError
{
    /**
     * @param  string|null  $motivo  mensaje propio de un Gate que negó el acceso: reemplaza la descripción
     * @return array{titulo: string, descripcion: string}
     */
    public static function de(int $status, ?string $motivo = null): array
    {
        $clave = Lang::has("errores.{$status}.titulo") ? (string) $status : ($status >= 500 ? '5xx' : '4xx');

        return [
            'titulo' => self::texto("errores.{$clave}.titulo"),
            'descripcion' => $motivo ?? self::texto("errores.{$clave}.descripcion"),
        ];
    }

    private static function texto(string $clave): string
    {
        $texto = __($clave);

        return is_string($texto) ? $texto : $clave;
    }
}
