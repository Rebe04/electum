<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\DecisionVoto;
use App\Enums\RangoEdad;
use App\Models\Consulta;

/**
 * Las 5 preguntas fijas de una consulta y sus opciones (RF-CON-01). La segunda pregunta ofrece
 * los candidatos sin "No sabe / No responde", más "Ninguna" (D-3): el servidor acepta exactamente eso.
 */
final class PreguntasConsulta
{
    /** Campos de la respuesta, en el orden de las preguntas. */
    public const array CAMPOS = ['intencion', 'segunda', 'decision', 'problema', 'edad'];

    /** @return list<array{campo: string, titulo: string, opciones: list<string>}> */
    public static function de(Consulta $consulta): array
    {
        return array_map(fn (string $campo): array => [
            'campo' => $campo,
            'titulo' => self::texto("consultas.preguntas.{$campo}.titulo"),
            'opciones' => self::opciones($consulta, $campo),
        ], self::CAMPOS);
    }

    /** @return list<string> */
    public static function opciones(Consulta $consulta, string $campo): array
    {
        return match ($campo) {
            'intencion' => $consulta->candidatos,
            'segunda' => [
                ...array_values(array_filter($consulta->candidatos, fn (string $c): bool => ! self::esNoSabe($c))),
                self::texto('consultas.ninguna'),
            ],
            'decision' => array_map(fn (DecisionVoto $d): string => $d->value, DecisionVoto::cases()),
            'problema' => $consulta->problemas,
            'edad' => array_map(fn (RangoEdad $e): string => $e->value, RangoEdad::cases()),
            default => [],
        };
    }

    /** Nombre corto de la pregunta, para los errores y el Excel. */
    public static function corto(string $campo): string
    {
        return self::texto("consultas.preguntas.{$campo}.corto");
    }

    /** "No sabe / No responde", con cualquier mayúscula o espacio alrededor de la barra. */
    private static function esNoSabe(string $opcion): bool
    {
        $normal = preg_replace('/\s*\/\s*/', '/', mb_strtolower(trim($opcion)));

        return $normal === preg_replace('/\s*\/\s*/', '/', mb_strtolower(self::texto('consultas.no_sabe')));
    }

    private static function texto(string $clave): string
    {
        $texto = __($clave);

        return is_string($texto) ? $texto : $clave;
    }
}
