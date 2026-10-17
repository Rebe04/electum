<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\TipoInforme;
use App\Support\Excel\Columna;
use App\Support\Excel\Hoja;
use Generator;
use Illuminate\Database\Query\Builder;
use stdClass;

/**
 * Un informe tabular (RF-INF-03) listo para la pantalla o para una hoja de Excel (RF-INF-04): las
 * mismas filas y el mismo orden en ambos. Las filas se leen con un cursor, sin cargar modelos.
 */
final readonly class TablaInforme
{
    /** @param  array<string, Columna>  $columnas  por clave, en orden */
    public function __construct(
        public TipoInforme $tipo,
        public array $columnas,
        private Builder $consulta,
    ) {}

    /** @return Generator<int, array<string, string|int|null>> */
    public function filas(): Generator
    {
        foreach ($this->consulta->cursor() as $fila) {
            yield $this->fila($fila);
        }
    }

    public function hoja(?string $titulo): Hoja
    {
        return new Hoja($this->tipo->etiqueta(), array_values($this->columnas), (function (): Generator {
            foreach ($this->filas() as $fila) {
                yield array_values($fila);
            }
        })(), $titulo);
    }

    /**
     * Las primeras `$cantidad` filas y cuántas tiene el informe (RF-INF-06).
     *
     * @return array{filas: list<array<string, string|int|null>>, total: int}
     */
    public function primeras(int $cantidad): array
    {
        $filas = [];
        $total = 0;

        // Solo se arman las filas que se devuelven; las demás solo se cuentan.
        foreach ($this->consulta->cursor() as $fila) {
            if ($total < $cantidad) {
                $filas[] = $this->fila($fila);
            }

            $total++;
        }

        return ['filas' => $filas, 'total' => $total];
    }

    /**
     * Para la página: a lo más `$limite` filas, el total de filas, la fila Total (sin Personas, que
     * no se suma) y la columna con barra (Personas o, si no hay, Registros).
     *
     * @return array<string, mixed>
     */
    public function paraPantalla(int $limite): array
    {
        $numericas = array_keys(array_filter($this->columnas, fn (Columna $columna): bool => $columna->numero));
        $sumas = array_fill_keys($numericas, 0);
        $filas = [];
        $total = 0;

        foreach ($this->filas() as $fila) {
            if ($total < $limite) {
                $filas[] = $fila;
            }

            foreach ($numericas as $clave) {
                $sumas[$clave] += (int) $fila[$clave];
            }

            $total++;
        }

        return [
            'titulo' => $this->tipo->titulo(),
            'columnas' => array_map(
                fn (string $clave, Columna $columna): array => ['clave' => $clave, 'titulo' => $columna->titulo, 'numero' => $columna->numero],
                array_keys($this->columnas),
                $this->columnas,
            ),
            'filas' => $filas,
            'total_filas' => $total,
            'totales' => $this->tipo->conTotal() ? [...$sumas, ...(isset($sumas['personas']) ? ['personas' => null] : [])] : null,
            'barra' => match (true) {
                isset($this->columnas['personas']) => 'personas',
                isset($this->columnas['registros']) => 'registros',
                default => null,
            },
        ];
    }

    /** @return array<string, string|int|null> */
    private function fila(stdClass $fila): array
    {
        $valores = [];

        foreach ($this->columnas as $clave => $columna) {
            $valor = $fila->{$clave} ?? null;
            $valores[$clave] = $valor === null ? null : ($columna->numero ? (int) $valor : (string) $valor);
        }

        return $valores;
    }
}
