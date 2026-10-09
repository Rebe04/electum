<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\MesasInvalidas;

/**
 * Mesas de un testigo: "1, 2, 5-7" ↔ [1, 2, 5, 6, 7] (RF-TES-02).
 */
final class MesasParser
{
    public const MAXIMO = 60;

    /**
     * @return list<int> ordenadas y sin repetidos
     *
     * @throws MesasInvalidas con la clave de traducción de `lang/es/mesas.php`
     */
    public static function leer(string $texto, ?int $mesasDelPuesto): array
    {
        $mesas = [];

        foreach (preg_split('/[,;\s\x{FEFF}]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $parte) {
            if (! preg_match('/^(\d{1,3})(?:-(\d{1,3}))?$/', $parte, $m)) {
                throw new MesasInvalidas('mesas.no_valida', ['parte' => $parte]);
            }

            $desde = (int) $m[1];
            $hasta = isset($m[2]) ? (int) $m[2] : $desde;

            if ($desde < 1 || $hasta < $desde || $hasta - $desde > self::MAXIMO) {
                throw new MesasInvalidas('mesas.rango', ['parte' => $parte]);
            }

            for ($mesa = $desde; $mesa <= $hasta; $mesa++) {
                $mesas[$mesa] = $mesa;
            }
        }

        if (count($mesas) > self::MAXIMO) {
            throw new MesasInvalidas('mesas.demasiadas');
        }

        sort($mesas);

        if ($mesasDelPuesto && $mesas !== [] && end($mesas) > $mesasDelPuesto) {
            throw new MesasInvalidas('mesas.puesto', ['mesas' => $mesasDelPuesto]);
        }

        return $mesas;
    }

    /**
     * Forma canónica "1, 2, 5", solo para mostrar.
     *
     * @param  list<int>  $mesas
     */
    public static function escribir(array $mesas): string
    {
        return implode(', ', $mesas);
    }
}
