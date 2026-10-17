<?php

declare(strict_types=1);

namespace App\Support\Importacion;

use App\Exceptions\ArchivoInvalido;
use DateTimeInterface;
use Generator;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;
use ZipArchive;

/**
 * Lee las filas de un archivo de importación (RF-IMP-02): la primera hoja de un .xlsx (OpenSpout, en
 * streaming) o un CSV (UTF-8 o Windows-1252, separador detectado, comillas estándar). El tipo se
 * reconoce por el contenido; un .xls antiguo se rechaza. Cada valor llega como texto recortado y cada
 * fila con su número (el de Excel, o la posición en el CSV).
 */
final class LectorHoja
{
    /** Descomprimido: protege de un .xlsx pequeño que se infla al abrirlo. */
    public const int MAXIMO_DESCOMPRIMIDO = 60 * 1024 * 1024;

    private const string FIRMA_ZIP = "PK\x03\x04";

    private const string FIRMA_XLS = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    /**
     * @param  string  $nombre  nombre original del archivo (solo para reconocer un .xls)
     * @return Generator<int, list<string>> número de fila => valores
     *
     * @throws ArchivoInvalido
     */
    public function filas(string $ruta, string $nombre): Generator
    {
        $inicio = (string) file_get_contents($ruta, length: 8);

        if ($inicio === '') {
            throw new ArchivoInvalido(__('importacion.archivo.vacio'));
        }

        if ($inicio === self::FIRMA_XLS || str_ends_with(mb_strtolower($nombre), '.xls')) {
            throw new ArchivoInvalido(__('importacion.archivo.xls'));
        }

        return str_starts_with($inicio, self::FIRMA_ZIP) ? $this->excel($ruta) : $this->csv($ruta);
    }

    /** @return Generator<int, list<string>> */
    private function excel(string $ruta): Generator
    {
        $this->revisarZip($ruta);
        $lector = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $lector->open($ruta);
        } catch (IOException) {
            throw new ArchivoInvalido(__('importacion.archivo.danado'));
        }

        try {
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $numero => $fila) {
                    // Una fórmula vale por su resultado guardado, nunca por su texto.
                    yield $numero => array_map(fn (Cell $celda): string => self::texto(
                        $celda instanceof FormulaCell ? $celda->getComputedValue() : $celda->getValue(),
                    ), array_values($fila->cells));
                }

                return; // Solo la primera hoja, por el orden de las pestañas.
            }

            throw new ArchivoInvalido(__('importacion.archivo.sin_hoja'));
        } catch (ArchivoInvalido $e) {
            throw $e;
        } catch (Throwable) {
            throw new ArchivoInvalido(__('importacion.archivo.danado'));
        } finally {
            $lector->close();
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

            $total = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += (int) ($zip->statIndex($i)['size'] ?? 0);

                if ($total > self::MAXIMO_DESCOMPRIMIDO) {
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
            is_float($valor) && floor($valor) === $valor && abs($valor) < 1e15 => sprintf('%.0f', $valor),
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
                yield $numero++ => $fila;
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
            yield $numero => $fila;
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

    private static function recortar(string $texto): string
    {
        return (string) preg_replace('/^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u', '', $texto);
    }
}
