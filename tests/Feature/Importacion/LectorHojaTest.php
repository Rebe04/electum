<?php

declare(strict_types=1);

use App\Exceptions\ArchivoInvalido;
use App\Support\Importacion\LectorHoja;
use OpenSpout\Common\Entity\Cell;

// RF-IMP-02: lectura de .xlsx y CSV.

/** @return array<int, list<string>> fila => valores */
function leerFilas(string $ruta, ?string $nombre = null): array
{
    return iterator_to_array((new LectorHoja)->filas($ruta, $nombre ?? basename($ruta)));
}

describe('Excel (.xlsx)', function () {
    it('lee la primera hoja por el orden de las pestañas, con el número de fila de Excel', function () {
        $ruta = libroXlsx([
            'Datos' => [['Nombre', 'Cédula'], [], ['  Ana  ', '123'], ['Beto', null]],
            'Otra' => [['no', 'se lee']],
        ]);

        expect(leerFilas($ruta))->toBe([
            1 => ['Nombre', 'Cédula'],
            2 => [],
            3 => ['Ana', '123'],
            4 => ['Beto', ''],
        ]);
    });

    it('un número entero llega sin decimales ni notación científica; uno con decimales queda igual', function () {
        $ruta = libroXlsx(['Hoja' => [[1.0, 25.00, 1.012345678E+9, 1.0123456789E+9, 3001234567, 12.5]]]);

        expect(leerFilas($ruta)[1])->toBe(['1', '25', '1012345678', '1012345678.9', '3001234567', '12.5']);
    });

    it('una fórmula se toma por su valor guardado, nunca por su texto', function () {
        $ruta = libroXlsx(['Hoja' => [[new Cell\FormulaCell('=1+1', null, null), 'texto']]]);
        // Excel guarda el resultado junto a la fórmula (OpenSpout no lo escribe).
        $zip = new ZipArchive;
        $zip->open($ruta);
        $hoja = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<f>1+1</f></c>', '<f>1+1</f><v>2</v></c>', $hoja));
        $zip->close();

        expect(leerFilas($ruta)[1])->toBe(['2', 'texto']);
    });

    it('un zip que no es un libro de Excel no es compatible', function () {
        $ruta = tempnam(sys_get_temp_dir(), 'zip').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<x/>');
        $zip->close();

        expect(fn () => leerFilas($ruta))->toThrow(ArchivoInvalido::class, 'no es compatible');
    });

    it('un .xlsx dañado se rechaza', function () {
        $ruta = archivoTemporal("PK\x03\x04basura que no es un zip", 'xlsx');

        expect(fn () => leerFilas($ruta))->toThrow(ArchivoInvalido::class, 'dañado');
    });

    it('rechaza un .xlsx que descomprimido pasa de 60 MB (bomba zip)', function () {
        $ruta = tempnam(sys_get_temp_dir(), 'bomba').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($ruta, ZipArchive::CREATE);
        $zip->addFromString('xl/workbook.xml', '<workbook/>');
        $zip->addFromString('xl/worksheets/sheet1.xml', str_repeat('0', 61 * 1024 * 1024));
        $zip->close();

        expect(filesize($ruta))->toBeLessThan(1024 * 1024)
            ->and(fn () => leerFilas($ruta))->toThrow(ArchivoInvalido::class, 'demasiado grande');
    });
});

describe('Excel: archivos maliciosos', function () {
    it('no resuelve entidades externas (XXE) del XML del libro', function () {
        $ruta = libroXlsx(['Hoja' => [['valor']]]);
        $zip = new ZipArchive;
        $zip->open($ruta);
        $hoja = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $hoja = str_replace('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>', '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE x [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>', $hoja);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('valor', '&xxe;', $hoja));
        $zip->close();

        try {
            $filas = leerFilas($ruta);
        } catch (ArchivoInvalido) {
            $filas = [];
        }

        expect(json_encode($filas))->not->toContain('root:');
    });

    it('no recorre millones de filas vacías', function () {
        $filas = array_fill(0, LectorHoja::MAXIMO_FILAS_LEIDAS + 5, []);
        $ruta = libroXlsx(['Hoja' => [['Nombre'], ...$filas, ['dato al final']]]);

        expect(fn () => leerFilas($ruta))->toThrow(ArchivoInvalido::class, 'filas con formato más allá de la fila 200.000');
    });

    it('acepta un libro con miles de filas vacías con formato después de los datos (como el sistema base)', function () {
        $ruta = libroXlsx(['Hoja' => [['Nombre'], ['Ana'], ...array_fill(0, 30_000, [])]]);

        expect(array_values(array_filter(leerFilas($ruta), fn (array $f) => $f !== [] && $f !== ['']))[1] ?? null)->toBe(['Ana']);
    });
});

describe('Excel antiguo (.xls)', function () {
    it('se rechaza por su contenido o por su extensión, indicando cómo guardarlo', function (string $contenido, string $nombre) {
        $ruta = archivoTemporal($contenido, 'bin');

        expect(fn () => leerFilas($ruta, $nombre))->toThrow(ArchivoInvalido::class, 'Libro de Excel (.xlsx)');
    })->with([
        'por contenido' => ["\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1resto", 'datos.csv'],
        'por extensión' => ["Nombre;Cédula\n", 'datos.XLS'],
    ]);
});

describe('CSV', function () {
    it('detecta el separador en la primera línea con contenido: ; tabulación o ,', function (string $separador) {
        $ruta = archivoTemporal("\n\nNombre{$separador}Cédula\nAna{$separador}123\n");

        expect(leerFilas($ruta))->toBe([1 => [''], 2 => [''], 3 => ['Nombre', 'Cédula'], 4 => ['Ana', '123']]);
    })->with([';' => [';'], 'tabulación' => ["\t"], ',' => [',']]);

    it('en empate gana ; luego tabulación luego ,; sin ninguno, una sola columna', function () {
        expect(leerFilas(archivoTemporal("a;b,c\n1;2,3\n"))[2])->toBe(['1', '2,3'])
            ->and(leerFilas(archivoTemporal("a\tb,c\n1\t2,3\n"))[2])->toBe(['1', '2,3'])
            ->and(leerFilas(archivoTemporal("solo\nuna\n")))->toBe([1 => ['solo'], 2 => ['una']]);
    });

    it('cuenta los separadores fuera de comillas', function () {
        expect(leerFilas(archivoTemporal("\"a,b,c\";d\n1;2\n"))[1])->toBe(['a,b,c', 'd']);
    });

    it('respeta comillas: separadores y saltos de línea dentro, "" es una comilla; la fila de varias líneas cuenta una', function () {
        $ruta = archivoTemporal("Nombre;Nota\n\"Pérez; Ana\";\"línea 1\nlínea 2\"\n\"Dice \"\"hola\"\"\";x\nO\"Brien;y\n");

        expect(leerFilas($ruta))->toBe([
            1 => ['Nombre', 'Nota'],
            2 => ['Pérez; Ana', "línea 1\nlínea 2"],
            3 => ['Dice "hola"', 'x'],
            4 => ['O"Brien', 'y'],
        ]);
    });

    it('admite saltos de línea de Windows, Unix y Mac antiguo', function () {
        expect(leerFilas(archivoTemporal("a;b\r\n1;2\r3;4\n5;6")))->toBe([1 => ['a', 'b'], 2 => ['1', '2'], 3 => ['3', '4'], 4 => ['5', '6']]);
    });

    it('lee UTF-8 (ignora la marca BOM) y, si no es UTF-8 válido, Windows-1252', function () {
        $utf8 = leerFilas(archivoTemporal("\u{FEFF}Municipio;Barrio\nPeñol;Álamos\n"));
        $ansi = leerFilas(archivoTemporal(mb_convert_encoding("Municipio;Barrio\nPeñol;Álamos — €\n", 'Windows-1252', 'UTF-8')));

        expect($utf8)->toBe([1 => ['Municipio', 'Barrio'], 2 => ['Peñol', 'Álamos']])
            ->and($ansi)->toBe([1 => ['Municipio', 'Barrio'], 2 => ['Peñol', 'Álamos — €']]);
    });

    it('una celda enorme se corta (ningún dato válido pasa de 120 caracteres)', function () {
        $filas = leerFilas(archivoTemporal("a;b\n".str_repeat('x', 100000).";y\n"));

        expect(mb_strlen($filas[2][0]))->toBe(LectorHoja::MAXIMO_CELDA)->and($filas[2][1])->toBe('y');
    });

    it('recorta cada valor', function () {
        expect(leerFilas(archivoTemporal("  Ana  ;\t 123 \n"))[1])->toBe(['Ana', '123']);
    });
});

it('rechaza un archivo vacío', function () {
    expect(fn () => leerFilas(archivoTemporal('')))->toThrow(ArchivoInvalido::class, 'vacío');
});
