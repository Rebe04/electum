<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Alertas de calidad de una consulta (RF-CON-07). Se calculan al consultar, por encuestador, solo
 * con respuestas no anuladas, en orden de hora de captura e id:
 * - Muchas en poco tiempo: si en [hora − 10 min, hora] (ambos incluidos) hay 6 o más, se marcan
 *   todas las de esa ventana.
 * - Idénticas seguidas: 4 o más consecutivas con el mismo barrio y las 5 respuestas iguales.
 */
final class AlertasConsulta
{
    public const int RAPIDAS = 6;

    public const int VENTANA_SEGUNDOS = 600;

    public const int IGUALES = 4;

    /**
     * @param  iterable<array{id: int, encuestador_id: int, barrio_id: int, segundos: int, firma: string}>  $respuestas  no anuladas, ordenadas por encuestador, hora e id
     * @return array<int, list<string>> motivos por id de respuesta, solo las marcadas
     */
    public static function marcar(iterable $respuestas): array
    {
        $porEncuestador = [];

        foreach ($respuestas as $r) {
            $porEncuestador[$r['encuestador_id']][] = $r;
        }

        $marcas = [];

        foreach ($porEncuestador as $lista) {
            self::rapidas($lista, $marcas);
            self::identicas($lista, $marcas);
        }

        return array_map(fn (array $motivos): array => array_keys($motivos), $marcas);
    }

    /**
     * @param  list<array{id: int, segundos: int}>  $lista
     * @param  array<int, array<string, true>>  $marcas
     */
    private static function rapidas(array $lista, array &$marcas): void
    {
        $motivo = (string) __('consultas.alertas.rapidas', ['n' => self::RAPIDAS, 'minutos' => intdiv(self::VENTANA_SEGUNDOS, 60)]);
        $inicio = 0;

        foreach ($lista as $i => $r) {
            while ($lista[$inicio]['segundos'] < $r['segundos'] - self::VENTANA_SEGUNDOS) {
                $inicio++;
            }

            if ($i - $inicio + 1 >= self::RAPIDAS) {
                for ($k = $inicio; $k <= $i; $k++) {
                    $marcas[$lista[$k]['id']][$motivo] = true;
                }
            }
        }
    }

    /**
     * @param  list<array{id: int, barrio_id: int, firma: string}>  $lista
     * @param  array<int, array<string, true>>  $marcas
     */
    private static function identicas(array $lista, array &$marcas): void
    {
        $firma = fn (int $i): string => $lista[$i]['barrio_id'].'|'.$lista[$i]['firma'];
        $total = count($lista);
        $i = 0;

        while ($i < $total) {
            $fin = $i;

            while ($fin + 1 < $total && $firma($fin + 1) === $firma($i)) {
                $fin++;
            }

            $largo = $fin - $i + 1;

            if ($largo >= self::IGUALES) {
                $motivo = (string) __('consultas.alertas.identicas', ['n' => $largo]);

                for ($k = $i; $k <= $fin; $k++) {
                    $marcas[$lista[$k]['id']][$motivo] = true;
                }
            }

            $i = $fin + 1;
        }
    }
}
