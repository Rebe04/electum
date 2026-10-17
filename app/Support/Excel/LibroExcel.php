<?php

declare(strict_types=1);

namespace App\Support\Excel;

use Closure;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Libro de Excel con el formato común de las exportaciones (RF-INF-05): título en la fila 1 (si
 * hay), encabezado en blanco y negrita sobre el azul noche de la marca, panel congelado bajo el
 * encabezado, autofiltro, anchos y números como número. Escribe en streaming (OpenSpout).
 *
 * Seguridad: todo texto se escribe como texto (nunca como fórmula, aunque empiece por "=") y sin
 * caracteres de control.
 */
final class LibroExcel
{
    // ARGB: OpenSpout escribe el color de fondo tal cual.
    private const string AZUL_NOCHE = 'FF0A0F2C';

    private const int MAXIMO_NOMBRE_HOJA = 31;

    /**
     * Descarga el libro. `$alTerminar` recibe las filas de datos escritas (p. ej. para auditar) y
     * `$siempre` corre al final, aunque la escritura falle (p. ej. para soltar un bloqueo). Si quien
     * descarga corta la conexión, la escritura sigue hasta el final: así también se audita.
     *
     * @param  iterable<Hoja>  $hojas
     * @param  (Closure(int): void)|null  $alTerminar
     * @param  (Closure(): void)|null  $siempre
     */
    public function descargar(string $archivo, iterable $hojas, ?Closure $alTerminar = null, ?Closure $siempre = null): StreamedResponse
    {
        return new StreamedResponse(function () use ($hojas, $alTerminar, $siempre): void {
            ignore_user_abort(true);

            try {
                $filas = $this->escribir('php://output', $hojas);

                if ($alTerminar !== null) {
                    $alTerminar($filas);
                }
            } finally {
                if ($siempre !== null) {
                    $siempre();
                }
            }
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $archivo, self::ascii($archivo)),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Escribe el libro en `$destino` y devuelve cuántas filas de datos escribió (sin títulos ni encabezados).
     *
     * @param  iterable<Hoja>  $hojas
     */
    public function escribir(string $destino, iterable $hojas): int
    {
        $escritor = new Writer;
        $escritor->openToFile($destino);
        $titulo = (new Style)->withFontBold(true)->withFontSize(14);
        $encabezado = (new Style)->withFontBold(true)->withFontColor('FFFFFF')->withBackgroundColor(self::AZUL_NOCHE);
        $usados = [];
        $total = 0;
        $primera = true;

        try {
            foreach ($hojas as $hoja) {
                $hojaActual = $primera ? $escritor->getCurrentSheet() : $escritor->addNewSheetAndMakeItCurrent();
                $primera = false;
                $hojaActual->setName(self::nombreDeHoja($hoja->nombre, $usados));

                $filaEncabezado = $hoja->titulo === null ? 1 : 3;
                $hojaActual->setSheetView((new SheetView)->withFreezeRow($filaEncabezado + 1));

                foreach ($hoja->columnas as $indice => $columna) {
                    $hojaActual->setColumnWidth($columna->ancho, $indice + 1);
                }

                if ($hoja->titulo !== null) {
                    $escritor->addRow(new Row([new Cell\StringCell(self::limpiar($hoja->titulo), $titulo)]));
                    $escritor->addRow(new Row([]));
                }

                $escritor->addRow(new Row(array_map(
                    fn (Columna $columna): Cell => new Cell\StringCell(self::limpiar($columna->titulo), $encabezado),
                    $hoja->columnas,
                )));

                $filas = 0;
                foreach ($hoja->filas as $valores) {
                    $escritor->addRow(new Row(self::celdas($hoja->columnas, $valores)));
                    $filas++;
                }

                $hojaActual->setAutoFilter(new AutoFilter(0, $filaEncabezado, max(count($hoja->columnas) - 1, 0), $filaEncabezado + $filas));
                $total += $filas;
            }
        } finally {
            $escritor->close();
        }

        return $total;
    }

    /**
     * @param  list<Columna>  $columnas
     * @param  array<int, string|int|float|null>  $valores
     * @return list<Cell>
     */
    private static function celdas(array $columnas, array $valores): array
    {
        $celdas = [];

        foreach ($columnas as $indice => $columna) {
            $valor = $valores[$indice] ?? null;

            $celdas[] = match (true) {
                $valor === null || $valor === '' => new Cell\EmptyCell(null),
                $columna->numero && (is_int($valor) || is_float($valor)) => new Cell\NumericCell($valor),
                // Siempre texto: un valor que empieza por "=" nunca se vuelve fórmula.
                default => new Cell\StringCell(self::limpiar((string) $valor)),
            };
        }

        return $celdas;
    }

    /** Sin caracteres de control (RF-INF-05), tampoco tabuladores ni saltos de línea. */
    private static function limpiar(string $texto): string
    {
        return (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $texto);
    }

    /**
     * Nombre válido para Excel: sin \ / ? * [ ] :, sin apóstrofos en los extremos, a lo más 31
     * caracteres y sin repetir (sin distinguir mayúsculas).
     *
     * @param  array<string, true>  $usados
     */
    private static function nombreDeHoja(string $nombre, array &$usados): string
    {
        $limpio = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\\\\\/?*\[\]:]/u', ' ', self::limpiar($nombre))));
        $limpio = trim(mb_substr(trim($limpio, "' "), 0, self::MAXIMO_NOMBRE_HOJA), "' ");
        $base = $limpio === '' ? 'Hoja' : $limpio;
        $candidato = $base;

        for ($n = 2; isset($usados[mb_strtolower($candidato)]) || mb_strtolower($candidato) === 'history'; $n++) {
            $sufijo = " ({$n})";
            $candidato = rtrim(mb_substr($base, 0, self::MAXIMO_NOMBRE_HOJA - mb_strlen($sufijo))).$sufijo;
        }

        $usados[mb_strtolower($candidato)] = true;

        return $candidato;
    }

    /** Nombre de archivo de respaldo para navegadores sin UTF-8 en Content-Disposition. */
    private static function ascii(string $archivo): string
    {
        $ascii = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $archivo));

        return $ascii === '' ? 'archivo.xlsx' : $ascii;
    }
}
