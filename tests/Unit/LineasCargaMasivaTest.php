<?php

declare(strict_types=1);

use App\Support\LineasCargaMasiva;

// RF-USU-04: lectura del texto pegado en la carga masiva de usuarios.

/**
 * Valores de cada línea leída, indexados por su número de línea.
 *
 * @return array<int, list<string>>
 */
function valoresLeidos(string $texto): array
{
    return array_column(LineasCargaMasiva::leer($texto), 'valores', 'linea');
}

describe('RF-USU-04 Líneas', function () {
    it('acepta saltos de línea de Windows y de Unix, y numera contando las líneas en blanco', function () {
        expect(valoresLeidos("L-001;Ana\r\n\r\n  \n\t \nL-002;Beto\nL-003;Carla"))->toBe([
            1 => ['L-001', 'Ana', '', '', ''],
            5 => ['L-002', 'Beto', '', '', ''],
            6 => ['L-003', 'Carla', '', '', ''],
        ]);
    });

    it('recorta los espacios de la línea pero conserva la tabulación inicial (columna vacía)', function () {
        expect(valoresLeidos("\u{FEFF}\tAna Pérez\t3001234567\n  ;Beto  "))->toBe([
            1 => ['', 'Ana Pérez', '3001234567', '', ''],
            2 => ['', 'Beto', '', '', ''],
        ]);
    });

    it('completa las columnas que faltan al final y descarta las sobrantes', function () {
        expect(valoresLeidos('L-001;Ana;300;C-001;lider;extra'))->toBe([1 => ['L-001', 'Ana', '300', 'C-001', 'lider']])
            ->and(valoresLeidos('Ana'))->toBe([1 => ['Ana', '', '', '', '']]);
    });

    it('sin texto no hay líneas', function () {
        expect(LineasCargaMasiva::leer(" \n\r\n\t"))->toBe([]);
    });
});

describe('RF-USU-04 Separador por línea', function () {
    it('elige en cada línea el separador que más aparece', function () {
        expect(valoresLeidos("L-001;Ana;300\nL-002\tBeto\t301\nL-003,Carla,302"))->toBe([
            1 => ['L-001', 'Ana', '300', '', ''],
            2 => ['L-002', 'Beto', '301', '', ''],
            3 => ['L-003', 'Carla', '302', '', ''],
        ]);
    });

    it('en empate gana ; y luego la tabulación', function (string $linea, array $esperado) {
        expect(valoresLeidos($linea))->toBe([1 => $esperado]);
    })->with([
        '; sobre ,' => ['L-001;Pérez, Ana', ['L-001', 'Pérez, Ana', '', '', '']],
        '; sobre tab' => ["L-001;Ana\tPérez", ['L-001', "Ana\tPérez", '', '', '']],
        'tab sobre ,' => ["L-001\tPérez, Ana", ['L-001', 'Pérez, Ana', '', '', '']],
        ', si aparece más' => ['L-001,Ana,300;301', ['L-001', 'Ana', '300;301', '', '']],
    ]);

    it('no cuenta los separadores que están entre comillas', function () {
        expect(valoresLeidos('"L;0;0;1",Ana'))->toBe([1 => ['L;0;0;1', 'Ana', '', '', '']]);
    });
});

describe('RF-USU-04 Comillas', function () {
    it('un valor entre comillas conserva el separador y "" es una comilla', function () {
        expect(valoresLeidos('L-001,"Pérez, Ana",  "300" ,,"lider"'))->toBe([1 => ['L-001', 'Pérez, Ana', '300', '', 'lider']])
            ->and(valoresLeidos('L-001;"Ana ""la Mona"" Pérez"'))->toBe([1 => ['L-001', 'Ana "la Mona" Pérez', '', '', '']]);
    });

    it('una comilla en medio de un valor sin comillas es un carácter normal', function () {
        expect(valoresLeidos('L-001;Ana "Tita" Pérez;30"0'))->toBe([1 => ['L-001', 'Ana "Tita" Pérez', '30"0', '', '']]);
    });

    it('una comilla sin cerrar llega hasta el final de la línea', function () {
        expect(valoresLeidos('L-001;"Ana;Pérez'))->toBe([1 => ['L-001', 'Ana;Pérez', '', '', '']]);
    });
});

describe('RF-USU-04 Encabezado', function () {
    it('reconoce el encabezado por las palabras nombre y código', function (string $linea, bool $esEncabezado) {
        $lineas = LineasCargaMasiva::leer($linea);

        expect(LineasCargaMasiva::esEncabezado($lineas[0]['valores']))->toBe($esEncabezado);
    })->with([
        ['Código;Nombre;Teléfono;Coordinador;Rol', true],
        ["CODIGO\tNOMBRE COMPLETO", true],
        ['nombre,código', true],
        ['L-001;Nombre', false],
        ['Código;Ana', false],
        ['Códigos;Nombres', false],
    ]);
});
