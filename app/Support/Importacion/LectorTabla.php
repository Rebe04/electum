<?php

declare(strict_types=1);

namespace App\Support\Importacion;

use App\Exceptions\ArchivoInvalido;
use Generator;

/**
 * Tabla de un archivo de importación (RF-IMP-03): el encabezado es la primera fila con alguna celda
 * no vacía y las filas con datos van debajo, con su número de Excel; las vacías se ignoran. Lo usan
 * la importación de referidos y la carga de puestos (RF-LIS-08).
 */
final readonly class LectorTabla
{
    public const int MAXIMO_FILAS = 5000;

    public function __construct(private LectorHoja $lector) {}

    /**
     * Columnas de cada campo, según `$columnas` (recibe el encabezado y lanza ArchivoInvalido si
     * faltan obligatorias), y las filas con datos de la primera hoja.
     *
     * @param  callable(list<string>): array<string, int>  $columnas
     * @return array{0: array<string, int>, 1: array<int, list<string>>}
     *
     * @throws ArchivoInvalido si el archivo no se puede leer o no tiene la forma esperada
     */
    public function leer(string $ruta, string $nombreArchivo, callable $columnas): array
    {
        return $this->tabla($this->lector->filas($ruta, $nombreArchivo), $columnas);
    }

    /**
     * Como `leer`, pero en la primera hoja (por el orden de las pestañas) cuyo encabezado tiene las
     * columnas obligatorias (RF-LIS-08): un libro puede traer antes un resumen u otras hojas. Si
     * ninguna las tiene, el error es el de la primera hoja con datos.
     *
     * @param  callable(list<string>): array<string, int>  $columnas
     * @return array{0: array<string, int>, 1: array<int, list<string>>}
     *
     * @throws ArchivoInvalido
     */
    public function leerHojaConColumnas(string $ruta, string $nombreArchivo, callable $columnas): array
    {
        $primerError = null;

        foreach ($this->lector->hojas($ruta, $nombreArchivo) as $filas) {
            foreach ($filas as $valores) {
                if (implode('', $valores) === '') {
                    continue;
                }

                try {
                    $columnas($valores);
                } catch (ArchivoInvalido $e) {
                    $primerError ??= $e;

                    continue 2;
                }

                // Esta hoja sirve: se sigue leyendo desde la fila después del encabezado.
                return $this->tabla(self::resto($filas), $columnas, $valores);
            }
        }

        throw $primerError ?? new ArchivoInvalido(__('importacion.archivo.sin_encabezado'));
    }

    /**
     * Las filas que quedan de una hoja ya empezada (sin la actual).
     *
     * @param  Generator<int, list<string>>  $filas
     * @return Generator<int, list<string>>
     */
    private static function resto(Generator $filas): Generator
    {
        $filas->next();

        while ($filas->valid()) {
            yield $filas->key() => $filas->current();
            $filas->next();
        }
    }

    /**
     * @param  iterable<int, list<string>>  $filasHoja
     * @param  callable(list<string>): array<string, int>  $columnas
     * @param  list<string>|null  $encabezado  si ya se leyó
     * @return array{0: array<string, int>, 1: array<int, list<string>>}
     */
    private function tabla(iterable $filasHoja, callable $columnas, ?array $encabezado = null): array
    {
        $mapa = $encabezado === null ? null : $columnas($encabezado);
        $filas = [];

        foreach ($filasHoja as $numero => $valores) {
            if (implode('', $valores) === '') {
                continue;
            }

            if ($mapa === null) {
                $mapa = $columnas($valores);

                continue;
            }

            if (count($filas) === self::MAXIMO_FILAS) {
                throw new ArchivoInvalido(__('importacion.archivo.demasiadas_filas', ['maximo' => self::MAXIMO_FILAS]));
            }

            $filas[$numero] = $valores;
        }

        if ($mapa === null) {
            throw new ArchivoInvalido(__('importacion.archivo.sin_encabezado'));
        }

        if ($filas === []) {
            throw new ArchivoInvalido(__('importacion.archivo.sin_filas'));
        }

        return [$mapa, $filas];
    }

    /**
     * Lanza el error de columnas faltantes si alguna obligatoria no está en `$columnas`.
     *
     * @param  array<string, int>  $columnas
     * @param  list<string>  $obligatorias
     *
     * @throws ArchivoInvalido
     */
    public static function exigir(array $columnas, array $obligatorias): void
    {
        $faltan = array_values(array_diff($obligatorias, array_keys($columnas)));

        if ($faltan !== []) {
            throw new ArchivoInvalido(__('importacion.archivo.faltan_columnas', [
                'columnas' => implode(', ', array_map(fn (string $campo): string => __("importacion.campos.{$campo}"), $faltan)),
            ]));
        }
    }
}
