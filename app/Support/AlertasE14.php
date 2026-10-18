<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Alertas propias de un reporte E-14 (RF-DIA-06 a y b). La (c), cifras distintas entre testigos
 * de la misma mesa, depende de los demás reportes y la calcula el tablero.
 */
final class AlertasE14
{
    /**
     * @param  array<int, int>  $votosCandidatos  votos de cada candidato (las llaves no importan)
     * @return list<string>
     */
    public static function de(int $urna, ?int $sufragantes, array $votosCandidatos, int $blanco, int $nulos, int $noMarcados): array
    {
        $alertas = [];
        $suma = array_sum($votosCandidatos) + $blanco + $nulos + $noMarcados;

        if ($suma !== $urna) {
            $alertas[] = __('dia.alertas.suma', ['suma' => $suma, 'urna' => $urna]);
        }

        if ($sufragantes !== null && $urna > $sufragantes) {
            $alertas[] = __('dia.alertas.sufragantes', ['urna' => $urna, 'sufragantes' => $sufragantes]);
        }

        return $alertas;
    }
}
