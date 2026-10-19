<?php

declare(strict_types=1);

namespace App\Support\Importacion;

use App\Exceptions\ArchivoInvalido;
use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;
use Throwable;
use ZipArchive;

/**
 * Lee las filas de un archivo de importación (RF-IMP-02): un .xlsx (OpenSpout, en streaming), su
 * primera hoja o, para la carga de puestos (RF-LIS-08), cada hoja en orden; o un CSV (UTF-8 o
 * Windows-1252, separador detectado, comillas estándar). El tipo se reconoce por el contenido; un
 * .xls antiguo se rechaza. Cada valor llega como texto recortado y cada fila con su número (el de
 * Excel, o la posición en el CSV).
 */
final class LectorHoja
{
    /** Descomprimido: protege de un .xlsx pequeño que se infla al abrirlo. */
    public const int MAXIMO_DESCOMPRIMIDO = 60 * 1024 * 1024;

    /**
     * Filas leídas, vacías incluidas: un archivo con millones de filas vacías no se recorre entero
     * (las de datos tienen su propio límite, RF-IMP-03). Alto a propósito: un Excel real suele traer
     * formato (bordes, colores) en miles de filas vacías y el sistema base lo aceptaba; el tamaño
     * descomprimido ya está acotado.
     */
    public const int MAXIMO_FILAS_LEIDAS = 200_000;

    /** Columnas por fila y caracteres por celda (una exportación de otro sistema puede traer muchas). */
    public const int MAXIMO_COLUMNAS = 200;

    public const int MAXIMO_CELDA = 500;

    private const string FIRMA_ZIP = "PK\x03\x04";

    private const string FIRMA_XLS = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    /**
     * Filas de la primera hoja, por el orden de las pestañas (un CSV es una sola hoja).
     *
     * @param  string  $nombre  nombre original del archivo (solo para reconocer un .xls)
     * @return Generator<int, list<string>> número de fila => valores
     *
     * @throws ArchivoInvalido
     */
    public function filas(string $ruta, string $nombre): Generator
    {
        return $this->esExcel($ruta, $nombre) ? self::primera($this->excel($ruta)) : $this->csv($ruta);
    }

    /**
     * Las filas de cada hoja, por el orden de las pestañas (RF-LIS-08). Cada hoja se recorre
     * antes de pasar a la siguiente.
     *
     * @return Generator<int, Generator<int, list<string>>>
     *
     * @throws ArchivoInvalido
     */
    public function hojas(string $ruta, string $nombre): Generator
    {
        return $this->esExcel($ruta, $nombre) ? $this->excel($ruta) : (fn (): Generator => yield $this->csv($ruta))();
    }

    /** Excel (.xlsx) por su contenido; un .xls antiguo o un archivo vacío se rechazan. */
    private function esExcel(string $ruta, string $nombre): bool
    {
        $inicio = (string) file_get_contents($ruta, length: 8);

        if ($inicio === '') {
            throw new ArchivoInvalido(__('importacion.archivo.vacio'));
        }

        if ($inicio === self::FIRMA_XLS || str_ends_with(mb_strtolower($nombre), '.xls')) {
            throw new ArchivoInvalido(__('importacion.archivo.xls'));
        }

        return str_starts_with($inicio, self::FIRMA_ZIP);
    }

    /**
     * @param  Generator<int, Generator<int, list<string>>>  $hojas
     * @return Generator<int, list<string>>
     */
    private static function primera(Generator $hojas): Generator
    {
        foreach ($hojas as $filas) {
            yield from $filas;

            return;
        }
    }

    /** @return Generator<int, Generator<int, list<string>>> */
    private function excel(string $ruta): Generator
    {
        $this->revisarZip($ruta);
        $lector = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $lector->open($ruta);
        } catch (Throwable) {
            throw new ArchivoInvalido(__('importacion.archivo.danado'));
        }

        try {
            $alguna = false;

            foreach ($lector->getSheetIterator() as $hoja) {
                $alguna = true;

                yield self::filasDeHoja($hoja);
            }

            if (! $alguna) {
                throw new ArchivoInvalido(__('importacion.archivo.sin_hoja'));
            }
        } catch (ArchivoInvalido $e) {
            throw $e;
        } catch (Throwable) {
            throw new ArchivoInvalido(__('importacion.archivo.danado'));
        } finally {
            $lector->close();
        }
    }

    /** @return Generator<int, list<string>> */
    private static function filasDeHoja(Sheet $hoja): Generator
    {
        try {
            foreach ($hoja->getRowIterator() as $numero => $fila) {
                self::revisarLimite($numero);

                // Una fórmula vale por su resultado guardado, nunca por su texto.
                yield $numero => array_map(fn (Cell $celda): string => self::texto(
                    $celda instanceof FormulaCell ? $celda->getComputedValue() : $celda->getValue(),
                ), array_slice(array_values($fila->cells), 0, self::MAXIMO_COLUMNAS));
            }
        } catch (ArchivoInvalido $e) {
            throw $e;
        } catch (Throwable) {
            throw new ArchivoInvalido(__('importacion.archivo.danado'));
        }
    }

    /** Un libro de Excel válido y que no pase del límite al descomprimirse. */
    private function revisarZip(string $ruta): void
    {
        $zip = new ZipArchive;

        if ($zip->open($ruta) !== true) {
            throw new ArchivoInvalido(__('importacion.archivo.danado'));
        }

        try {
            if ($zip->locateName('xl/workbook.xml') === false) {
                throw new ArchivoInvalido(__('importacion.archivo.no_compatible'));
            }

            // Se cuentan los bytes que de verdad salen al descomprimir: el tamaño declarado en el zip
            // lo escribe quien arma el archivo.
            $declarado = 0;
            $real = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $declarado += (int) ($zip->statIndex($i)['size'] ?? 0);
                $flujo = $zip->getStreamIndex($i);

                if ($flujo === false) {
                    throw new ArchivoInvalido(__('importacion.archivo.danado'));
                }

                try {
                    while ($declarado <= self::MAXIMO_DESCOMPRIMIDO && $real <= self::MAXIMO_DESCOMPRIMIDO && ! feof($flujo)) {
                        $real += strlen((string) fread($flujo, 1024 * 1024));
                    }
                } finally {
                    fclose($flujo);
                }

                if ($declarado > self::MAXIMO_DESCOMPRIMIDO || $real > self::MAXIMO_DESCOMPRIMIDO) {
                    throw new ArchivoInvalido(__('importacion.archivo.muy_grande'));
                }
            }
        } finally {
            $zip->close();
        }
    }

    /** Valor de una celda como texto: un número entero sin decimales ni notación científica. */
    private static function texto(mixed $valor): string
    {
        $texto = match (true) {
            $valor === null => '',
            is_float($valor) && floor($valor) === $valor && is_finite($valor) => number_format($valor, 0, '', ''),
            is_float($valor) => (string) $valor,
            is_bool($valor) => $valor ? 'VERDADERO' : 'FALSO',
            $valor instanceof DateTimeInterface => $valor->format('Y-m-d'),
            is_scalar($valor) => (string) $valor,
            default => '',
        };

        return self::recortar($texto);
    }

    /** @return Generator<int, list<string>> */
    private function csv(string $ruta): Generator
    {
        $contenido = (string) file_get_contents($ruta);

        if (! mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = (string) mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }

        $contenido = (string) preg_replace('/^\x{FEFF}/u', '', $contenido);
        $separador = self::separador($contenido);
        $largo = strlen($contenido);
        $fila = [];
        $valor = '';
        $comillas = false;
        $empezado = false; // el valor actual ya tiene caracteres (una comilla en medio es normal)
        $numero = 1;

        for ($i = 0; $i < $largo; $i++) {
            $c = $contenido[$i];

            if ($comillas) {
                if ($c === '"') {
                    if (($contenido[$i + 1] ?? '') === '"') {
                        $valor .= '"';
                        $i++;
                    } else {
                        $comillas = false;
                    }
                } else {
                    $valor .= $c;
                }

                continue;
            }

            if ($c === '"' && ! $empezado) {
                $comillas = true;
                $empezado = true;
            } elseif ($c === $separador) {
                $fila[] = self::recortar($valor);
                $valor = '';
                $empezado = false;
            } elseif ($c === "\r" || $c === "\n") {
                $fila[] = self::recortar($valor);
                self::revisarLimite($numero);
                yield $numero++ => array_slice($fila, 0, self::MAXIMO_COLUMNAS);
                $fila = [];
                $valor = '';
                $empezado = false;

                if ($c === "\r" && ($contenido[$i + 1] ?? '') === "\n") {
                    $i++;
                }
            } else {
                $valor .= $c;
                $empezado = $empezado || trim($c) !== '';
            }
        }

        if ($valor !== '' || $fila !== []) {
            $fila[] = self::recortar($valor);
            self::revisarLimite($numero);
            yield $numero => array_slice($fila, 0, self::MAXIMO_COLUMNAS);
        }
    }

    /**
     * El que más aparece fuera de comillas en la primera línea con contenido; en empate `;`, luego
     * tabulación, luego `,`; si no aparece ninguno, `;` (una sola columna).
     */
    private static function separador(string $contenido): string
    {
        foreach (preg_split('/\r\n|\r|\n/', $contenido) ?: [] as $linea) {
            if (trim($linea) === '') {
                continue;
            }

            $sinComillas = (string) preg_replace('/"[^"]*"/', '', $linea);
            $cuentas = [';' => substr_count($sinComillas, ';'), "\t" => substr_count($sinComillas, "\t"), ',' => substr_count($sinComillas, ',')];
            $mayor = max($cuentas);

            return $mayor === 0 ? ';' : (string) array_search($mayor, $cuentas, true);
        }

        return ';';
    }

    /** Recortado y a lo más MAXIMO_CELDA caracteres (antes de la expresión regular, por costo). */
    private static function recortar(string $texto): string
    {
        $corto = mb_substr(ltrim($texto), 0, self::MAXIMO_CELDA);

        return (string) preg_replace('/^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u', '', $corto);
    }

    private static function revisarLimite(int $numero): void
    {
        if ($numero > self::MAXIMO_FILAS_LEIDAS) {
            throw new ArchivoInvalido(__('importacion.archivo.filas_con_formato', ['fila' => number_format(self::MAXIMO_FILAS_LEIDAS, 0, ',', '.')]));
        }
    }
}
