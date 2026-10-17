<?php

declare(strict_types=1);

use App\Support\Excel\Columna;
use App\Support\Excel\Hoja;
use App\Support\Excel\LibroExcel;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

// RF-INF-05: formato común de todas las exportaciones.

/**
 * Escribe el libro en un archivo temporal y lo devuelve con las filas escritas.
 *
 * @param  list<Hoja>  $hojas
 * @return array{0: string, 1: int}
 */
function escribirLibro(array $hojas): array
{
    $ruta = tempnam(sys_get_temp_dir(), 'libro').'.xlsx';
    $filas = (new LibroExcel)->escribir($ruta, $hojas);

    return [$ruta, $filas];
}

/**
 * Hojas del archivo: nombre => filas (valores de cada celda, con su tipo PHP).
 *
 * @return array<string, list<array<int, mixed>>>
 */
function leerLibro(string $ruta): array
{
    $lector = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
    $lector->open($ruta);
    $hojas = [];

    foreach ($lector->getSheetIterator() as $hoja) {
        $filas = [];
        foreach ($hoja->getRowIterator() as $fila) {
            // Sin las celdas vacías del final (el lector completa hasta el ancho de la hoja).
            $valores = $fila->toArray();
            while ($valores !== [] && end($valores) === '') {
                array_pop($valores);
            }
            $filas[] = array_values($valores);
        }
        $hojas[$hoja->getName()] = $filas;
    }

    $lector->close();

    return $hojas;
}

/** XML de una parte del archivo (p. ej. `xl/worksheets/sheet1.xml`). */
function parteDelLibro(string $ruta, string $parte): string
{
    $zip = new ZipArchive;
    $zip->open($ruta);
    $xml = (string) $zip->getFromName($parte);
    $zip->close();

    return $xml;
}

/** @param  iterable<array<int, string|int|float|null>>  $filas */
function hojaDePrueba(iterable $filas, ?string $titulo = 'Personas por barrio'): Hoja
{
    return new Hoja('Por barrio', [
        new Columna('Barrio / vereda', 30),
        new Columna('Personas', 12, numero: true),
        new Columna('Nota', 20),
    ], $filas, $titulo);
}

it('escribe título, fila vacía, encabezado y datos, con números como número', function () {
    [$ruta, $filas] = escribirLibro([hojaDePrueba([['Centro', 3, 'ok'], ['La Esperanza', 2, null]])]);

    expect($filas)->toBe(2)
        ->and(leerLibro($ruta))->toBe(['Por barrio' => [
            ['Personas por barrio'],
            [],
            ['Barrio / vereda', 'Personas', 'Nota'],
            ['Centro', 3, 'ok'],
            ['La Esperanza', 2],
        ]]);
});

it('sin título el encabezado va en la primera fila', function () {
    [$ruta] = escribirLibro([hojaDePrueba([['Centro', 3, '']], titulo: null)]);

    expect(leerLibro($ruta)['Por barrio'])->toBe([['Barrio / vereda', 'Personas', 'Nota'], ['Centro', 3]]);
});

it('congela el panel bajo el encabezado, pone autofiltro y los anchos de columna', function () {
    [$ruta] = escribirLibro([hojaDePrueba([['Centro', 3, 'a'], ['Norte', 1, 'b']])]);
    $hoja = parteDelLibro($ruta, 'xl/worksheets/sheet1.xml');

    expect($hoja)->toContain('<pane ySplit="3" topLeftCell="A4" activePane="bottomLeft" state="frozen"/>')
        ->toContain('<autoFilter ref="A3:C5"/>')
        ->toMatch('/<col min="1" max="1" width="30"/')
        ->toMatch('/<col min="2" max="2" width="12"/');
});

it('el encabezado va en blanco y negrita sobre el azul noche, y el título en negrita 14', function () {
    [$ruta] = escribirLibro([hojaDePrueba([])]);
    $estilos = parteDelLibro($ruta, 'xl/styles.xml');

    expect($estilos)->toContain('<sz val="14"/>')
        ->toContain('<color rgb="FFFFFFFF"/>')
        ->toContain('<fgColor rgb="FF0A0F2C"/>');
});

it('nunca escribe fórmulas: un texto que empieza con "=" queda como texto', function () {
    [$ruta] = escribirLibro([hojaDePrueba([['=HYPERLINK("http://x.example","clic")', 1, '+57 300'], ['@SUM(A1)', 2, '-1']])]);

    expect(leerLibro($ruta)['Por barrio'][3])->toBe(['=HYPERLINK("http://x.example","clic")', 1, '+57 300'])
        ->and(parteDelLibro($ruta, 'xl/worksheets/sheet1.xml'))->not->toContain('<f>');
});

it('quita los caracteres de control de los textos', function () {
    [$ruta] = escribirLibro([hojaDePrueba([["Cen\u{0}tro\u{7}\u{1B}", 3, "a\tb\nc"]])]);

    expect(leerLibro($ruta)['Por barrio'][3])->toBe(['Centro', 3, "a\tb\nc"]);
});

it('una columna numérica con texto lo deja como texto, y una de texto no convierte números', function () {
    [$ruta] = escribirLibro([hojaDePrueba([['0012', 'Sin dato', 5]])]);

    expect(leerLibro($ruta)['Por barrio'][3])->toBe(['0012', 'Sin dato', '5']);
});

it('sanea los nombres de hoja: sin \\ / ? * [ ] :, a lo más 31 caracteres y sin repetir', function () {
    $hoja = fn (string $nombre) => new Hoja($nombre, [new Columna('A')], []);

    [$ruta] = escribirLibro([
        $hoja('Por puesto: [norte]/sur?*\\'),
        $hoja(str_repeat('Personas por municipio ', 3)),
        $hoja(str_repeat('Personas por municipio ', 3)),
        $hoja("'?'"),
    ]);

    expect(array_keys(leerLibro($ruta)))->toBe([
        'Por puesto norte sur',
        'Personas por municipio Personas',
        'Personas por municipio Pers (2)',
        'Hoja',
    ]);
});

it('lee las filas una sola vez, en orden, aunque vengan de un generador', function () {
    $leidas = 0;
    $filas = (function () use (&$leidas) {
        foreach (range(1, 1000) as $n) {
            $leidas++;
            yield ["Barrio {$n}", $n, null];
        }
    })();

    [$ruta, $total] = escribirLibro([hojaDePrueba($filas)]);

    expect($total)->toBe(1000)->and($leidas)->toBe(1000)
        ->and(count(leerLibro($ruta)['Por barrio']))->toBe(1003);
});

it('la descarga es privada, sin caché, con el nombre del archivo, y avisa las filas escritas', function () {
    $escritas = null;
    $respuesta = (new LibroExcel)->descargar('referidos-sin_mesa-2026-10-17.xlsx', [hojaDePrueba([['Centro', 3, null], ['Norte', 1, null]])], function (int $filas) use (&$escritas) {
        $escritas = $filas;
    });

    ob_start();
    $respuesta->sendContent();
    $contenido = (string) ob_get_clean();

    expect($respuesta->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->and($respuesta->headers->get('Content-Disposition'))->toBe('attachment; filename=referidos-sin_mesa-2026-10-17.xlsx')
        ->and($respuesta->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($respuesta->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and(substr($contenido, 0, 2))->toBe('PK')
        ->and($escritas)->toBe(2);
});

it('un nombre de archivo con tildes lleva un respaldo en ASCII', function () {
    $respuesta = (new LibroExcel)->descargar('día-e-2026-10-17.xlsx', []);

    expect($respuesta->headers->get('Content-Disposition'))
        ->toBe("attachment; filename=dia-e-2026-10-17.xlsx; filename*=utf-8''d%C3%ADa-e-2026-10-17.xlsx");
});
