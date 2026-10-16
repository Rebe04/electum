<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Lectura del texto pegado en la carga masiva de usuarios (RF-USU-04): una persona por línea,
 * separador elegido en cada línea (`;`, tabulación o `,`) y valores entre comillas al estilo CSV.
 */
final class LineasCargaMasiva
{
    /** Columnas: código, nombre, teléfono, código del coordinador, rol. */
    public const int COLUMNAS = 5;

    /** Separadores en orden de preferencia ante un empate. */
    private const array SEPARADORES = [';', "\t", ','];

    /**
     * Líneas con contenido (también el encabezado, si lo hay), con su número dentro del texto.
     *
     * @return list<array{linea: int, valores: list<string>}>
     */
    public static function leer(string $texto): array
    {
        $lineas = [];

        foreach (preg_split('/\r\n|\n|\r/', $texto) ?: [] as $i => $linea) {
            // Solo espacios: una tabulación al principio es una columna vacía (fila de Excel sin código).
            $linea = (string) preg_replace('/^[ \x{00A0}\x{FEFF}]+|[ \x{00A0}\x{FEFF}]+$/u', '', $linea);

            if (trim($linea) !== '') {
                $lineas[] = ['linea' => $i + 1, 'valores' => self::valores($linea)];
            }
        }

        return $lineas;
    }

    /**
     * La línea es un encabezado si tiene las palabras "nombre" y "código" (con o sin tilde).
     *
     * @param  list<string>  $valores
     */
    public static function esEncabezado(array $valores): bool
    {
        $palabras = explode(' ', Normalizador::encabezado(implode(' ', $valores)));

        return in_array('nombre', $palabras, true) && in_array('codigo', $palabras, true);
    }

    /**
     * Valores de la línea con el separador que más aparece fuera de comillas, completados o
     * recortados a las columnas de la carga.
     *
     * @return list<string>
     */
    private static function valores(string $linea): array
    {
        $mejor = [];

        foreach (self::SEPARADORES as $separador) {
            $valores = self::dividir($linea, $separador);

            if (count($valores) > count($mejor)) {
                $mejor = $valores;
            }
        }

        return array_slice(array_pad($mejor, self::COLUMNAS, ''), 0, self::COLUMNAS);
    }

    /**
     * Divide la línea por $separador. Un valor que empieza por comilla va hasta la comilla de
     * cierre (`""` es una comilla); una comilla en medio de un valor es un carácter normal.
     *
     * @return non-empty-list<string>
     */
    private static function dividir(string $linea, string $separador): array
    {
        $valores = [];
        $actual = '';
        $entreComillas = false;
        $largo = strlen($linea);

        // Por bytes: los separadores y la comilla son ASCII y nunca aparecen dentro de un carácter UTF-8.
        for ($i = 0; $i < $largo; $i++) {
            $c = $linea[$i];

            if ($entreComillas) {
                if ($c !== '"') {
                    $actual .= $c;
                } elseif (($linea[$i + 1] ?? '') === '"') {
                    $actual .= '"';
                    $i++;
                } else {
                    $entreComillas = false;
                }
            } elseif ($c === $separador) {
                $valores[] = trim($actual);
                $actual = '';
            } elseif ($c === '"' && trim($actual) === '') {
                $entreComillas = true;
                $actual = '';
            } else {
                $actual .= $c;
            }
        }

        $valores[] = trim($actual);

        return $valores;
    }
}
