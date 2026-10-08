<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ErrorNegocio;

/**
 * Mesas de un testigo: "1, 2, 5-7" ↔ [1, 2, 5, 6, 7] (RF-TES-02, testigos.js:17).
 */
final class MesasParser
{
    public const MAXIMO = 60;

    /**
     * @return list<int> ordenadas y sin repetidos
     *
     * @throws ErrorNegocio con el mensaje literal del legado
     */
    public static function leer(mixed $valor, ?int $mesasDelPuesto = null): array
    {
        $texto = trim(Normalizador::cadena($valor), " \t\n\r\0\x0B");

        if ($texto === '') {
            return [];
        }

        $mesas = [];

        foreach (preg_split('/[,;'.Normalizador::ESPACIOS.']+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $parte) {
            if (! preg_match('/^(\d{1,3})(?:-(\d{1,3}))?$/', $parte, $m)) {
                throw new ErrorNegocio("Mesas: \"{$parte}\" no es válido. Use números separados por coma, por ejemplo 1, 2, 5-7.");
            }

            $desde = (int) $m[1];
            $hasta = isset($m[2]) ? (int) $m[2] : $desde;

            if ($desde < 1 || $hasta < $desde || $hasta - $desde > self::MAXIMO) {
                throw new ErrorNegocio("Mesas: el rango \"{$parte}\" no es válido.");
            }

            for ($mesa = $desde; $mesa <= $hasta; $mesa++) {
                $mesas[$mesa] = $mesa;
            }
        }

        if (count($mesas) > self::MAXIMO) {
            throw new ErrorNegocio('Demasiadas mesas para un solo testigo.');
        }

        sort($mesas);

        if ($mesasDelPuesto && end($mesas) > $mesasDelPuesto) {
            throw new ErrorNegocio("Este puesto tiene {$mesasDelPuesto} mesas. Revise los números de mesa.");
        }

        return $mesas;
    }

    /**
     * @param  list<int>  $mesas
     */
    public static function escribir(array $mesas): ?string
    {
        return $mesas === [] ? null : implode(', ', $mesas);
    }
}
