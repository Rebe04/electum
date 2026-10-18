<?php

declare(strict_types=1);

namespace App\Support\Mapas;

use App\Exceptions\TrazadoInvalido;

/**
 * Contorno de una zona del mapa (doc 04 §7.2): datos de trazado SVG con solo `M`, `L`, `H`, `V`
 * y `Z` absolutos, o pares de coordenadas después de un `M`. Cada contorno se cierra con `Z`.
 */
final readonly class Trazado
{
    /** @param  list<list<array{float, float}>>  $contornos */
    private function __construct(public array $contornos) {}

    /**
     * @throws TrazadoInvalido
     */
    public static function leer(string $datos): self
    {
        if (preg_match('/[A-Za-z]/', (string) preg_replace('/[MLHVZ]/', '', $datos), $comando) === 1) {
            throw new TrazadoInvalido('comando', ['comando' => $comando[0]]);
        }

        if (preg_match('/^(?:[\s,]*(?:[MLHVZ]|-?\d+(?:\.\d+)?))*[\s,]*$/', $datos) !== 1) {
            throw new TrazadoInvalido('sintaxis');
        }

        preg_match_all('/[MLHVZ]|-?\d+(?:\.\d+)?/', $datos, $coincidencias);
        $piezas = $coincidencias[0];

        $contornos = [];
        $actual = null;
        $comando = null;
        $x = $y = 0.0;

        for ($i = 0, $total = count($piezas); $i < $total; $i++) {
            $pieza = $piezas[$i];

            if (! is_numeric($pieza)) {
                if ($comando === 'M' && $actual === []) {
                    throw new TrazadoInvalido('sintaxis');
                }

                if ($pieza === 'M') {
                    if ($actual !== null) {
                        throw new TrazadoInvalido('abierto');
                    }
                    $actual = [];
                } elseif ($actual === null) {
                    throw new TrazadoInvalido('sintaxis');
                } elseif ($pieza === 'Z') {
                    if (count($actual) < 3) {
                        throw new TrazadoInvalido('sintaxis');
                    }
                    $contornos[] = $actual;
                    $actual = null;
                    $pieza = null;
                }

                $comando = $pieza;

                continue;
            }

            if ($comando === null || $actual === null) {
                throw new TrazadoInvalido('sintaxis');
            }

            if ($comando === 'H') {
                $x = (float) $pieza;
            } elseif ($comando === 'V') {
                $y = (float) $pieza;
            } else {
                $siguiente = $piezas[$i + 1] ?? null;
                if (! is_numeric($siguiente)) {
                    throw new TrazadoInvalido('sintaxis');
                }
                [$x, $y] = [(float) $pieza, (float) $siguiente];
                $i++;
                // Los pares que siguen a un M son líneas (L implícito).
                $comando = 'L';
            }

            $actual[] = [$x, $y];
        }

        if ($actual !== null) {
            throw new TrazadoInvalido('abierto');
        }

        if ($contornos === []) {
            throw new TrazadoInvalido('sintaxis');
        }

        if (preg_match('/\d\.\d{2,}/', $datos) === 1) {
            throw new TrazadoInvalido('decimales');
        }

        return new self($contornos);
    }

    /** Todas las coordenadas caen dentro de un lienzo de ancho × alto (origen arriba a la izquierda). */
    public function dentroDe(int $ancho, int $alto): bool
    {
        foreach ($this->contornos as $contorno) {
            foreach ($contorno as [$x, $y]) {
                if ($x < 0 || $y < 0 || $x > $ancho || $y > $alto) {
                    return false;
                }
            }
        }

        return true;
    }

    /** El punto está dentro de la zona según la regla par-impar (`fill-rule: evenodd`). */
    public function contiene(float $x, float $y): bool
    {
        $dentro = false;

        foreach ($this->contornos as $contorno) {
            $anterior = $contorno[count($contorno) - 1];

            foreach ($contorno as $punto) {
                [$x1, $y1] = $anterior;
                [$x2, $y2] = $punto;

                if (($y1 > $y) !== ($y2 > $y) && $x < ($x2 - $x1) * ($y - $y1) / ($y2 - $y1) + $x1) {
                    $dentro = ! $dentro;
                }

                $anterior = $punto;
            }
        }

        return $dentro;
    }
}
