<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Alertas de calidad de una consulta (RF-CON-07). Se calculan al consultar, por encuestador, solo
 * con respuestas no anuladas, en orden de hora de captura e id:
 * - Muchas en poco tiempo: si en [hora − 10 min, hora] (ambos incluidos) hay 6 o más, se marcan
 *   todas las de esa ventana.
 * - Idénticas seguidas: 4 o más consecutivas con el mismo barrio y las 5 respuestas iguales.
 *
 * Recorre las respuestas de un encuestador a la vez: la memoria depende del encuestador con más
 * respuestas, no de toda la consulta.
 *
 * @phpstan-type Fila array{id: int, encuestador_id: int, barrio_id: int, segundos: int, firma: string}
 */
final class AlertasConsulta
{
    public const int RAPIDAS = 6;

    public const int VENTANA_SEGUNDOS = 600;

    public const int IGUALES = 4;

    /**
     * Motivos por id de respuesta marcada y, por encuestador, el resumen de sus motivos y sus
     * respuestas marcadas en orden de hora.
     *
     * @param  iterable<Fila>  $respuestas  no anuladas, ordenadas por encuestador, hora e id
     * @return array{marcas: array<int, list<string>>, por_encuestador: array<int, array{resumen: list<string>, ids: list<int>}>}
     */
    public static function calcular(iterable $respuestas): array
    {
        $resultado = ['marcas' => [], 'por_encuestador' => []];
        $lista = [];
        $actual = null;

        foreach ($respuestas as $r) {
            if ($actual !== null && $r['encuestador_id'] !== $actual) {
                self::encuestador($actual, $lista, $resultado);
                $lista = [];
            }

            $actual = $r['encuestador_id'];
            $lista[] = $r;
        }

        if ($actual !== null) {
            self::encuestador($actual, $lista, $resultado);
        }

        return $resultado;
    }

    /**
     * Resumen de los motivos de un encuestador (RF-CON-06): uno por tipo de alerta, sin repetir
     * "4 respuestas idénticas seguidas" y "7 respuestas idénticas seguidas".
     *
     * @param  list<string>  $motivos
     * @return list<string>
     */
    public static function resumen(array $motivos): array
    {
        $rapidas = self::motivoRapidas();
        $tipos = [];

        foreach ($motivos as $motivo) {
            $tipos[$motivo === $rapidas ? $rapidas : (string) __('consultas.alertas.identicas_resumen', ['n' => self::IGUALES])] = true;
        }

        return array_keys($tipos);
    }

    /**
     * @param  list<Fila>  $lista
     * @param  array{marcas: array<int, list<string>>, por_encuestador: array<int, array{resumen: list<string>, ids: list<int>}>}  $resultado
     */
    private static function encuestador(int $encuestador, array $lista, array &$resultado): void
    {
        /** @var array<int, array<string, true>> $marcas */
        $marcas = [];
        self::rapidas($lista, $marcas);
        self::identicas($lista, $marcas);

        if ($marcas === []) {
            return;
        }

        $ids = [];
        $motivos = [];

        foreach ($lista as $r) {
            if (isset($marcas[$r['id']])) {
                $suyos = array_keys($marcas[$r['id']]);
                $resultado['marcas'][$r['id']] = $suyos;
                $ids[] = $r['id'];
                array_push($motivos, ...$suyos);
            }
        }

        $resultado['por_encuestador'][$encuestador] = ['resumen' => self::resumen($motivos), 'ids' => $ids];
    }

    private static function motivoRapidas(): string
    {
        return (string) __('consultas.alertas.rapidas', ['n' => self::RAPIDAS, 'minutos' => intdiv(self::VENTANA_SEGUNDOS, 60)]);
    }

    /**
     * @param  list<Fila>  $lista
     * @param  array<int, array<string, true>>  $marcas
     */
    private static function rapidas(array $lista, array &$marcas): void
    {
        $motivo = self::motivoRapidas();
        $inicio = 0;
        $marcadoHasta = -1;

        foreach ($lista as $i => $r) {
            while ($lista[$inicio]['segundos'] < $r['segundos'] - self::VENTANA_SEGUNDOS) {
                $inicio++;
            }

            if ($i - $inicio + 1 >= self::RAPIDAS) {
                // Las de la ventana ya marcadas por la anterior no se recorren otra vez.
                for ($k = max($inicio, $marcadoHasta + 1); $k <= $i; $k++) {
                    $marcas[$lista[$k]['id']][$motivo] = true;
                }

                $marcadoHasta = $i;
            }
        }
    }

    /**
     * @param  list<Fila>  $lista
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
