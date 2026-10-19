<?php

declare(strict_types=1);

use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

const ENCABEZADO_PUESTOS = ['Departamento', 'Municipio', 'Puesto de votación', 'Numero de mesas'];

/** Filas del archivo, desde la fila 2 (ver escenarioPuestos). */
const FILAS_PUESTOS = [
    ['Meta', 'San Martín', 'Colegio Central', '8'],          // 2: mesas 6 → 8
    ['', 'san martin', 'escuela norte', ''],                 // 3: sin cambios (celda vacía)
    ['', 'San Martín', 'Cerrado', '4'],                      // 4: inactivo, mesas 3 → 4
    ['Meta', 'Granada', 'I.E. Granada', '10'],               // 5: sin cambios (mismas mesas)
    ['Meta', 'Granada', 'Colegio Nuevo', '5'],               // 6: nuevo
    ['', 'San Martín', 'Coliseo   Municipal', ''],           // 7: nuevo, sin mesas
    ['', 'Ciudad Inventada', 'Escuela', '2'],                // 8: error
    ['', 'San Martín', 'Otro Puesto', '501'],                // 9: error
    ['', 'San Martín', '', '3'],                             // 10: error
    ['', 'San Martín', 'COLISEO MUNICIPAL', '2'],            // 11: error (repetido)
    ['', '', 'Algún Puesto', '2'],                           // 12: error
    ['', 'San Martín', 'Escuela Sur', '2.5'],                // 13: error
    ['', 'San Martín', 'colegio simon bolivar', '5'],        // 14: mesas 4 → 5 (sin tildes)
];

/** Puestos ya cargados: San Martín (tres activos y uno inactivo) y Granada (uno). */
function escenarioPuestos(): Usuario
{
    Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id, 'mesas' => 6]);
    Puesto::factory()->create(['nombre' => 'Escuela Norte', 'municipio_id' => sanMartin()->id, 'mesas' => null]);
    Puesto::factory()->create(['nombre' => 'Colegio Simón Bolívar', 'municipio_id' => sanMartin()->id, 'mesas' => 4]);
    Puesto::factory()->inactivo()->create(['nombre' => 'Cerrado', 'municipio_id' => sanMartin()->id, 'mesas' => 3]);
    Puesto::factory()->create(['nombre' => 'I.E. Granada', 'municipio_id' => granada()->id, 'mesas' => 10]);

    return Usuario::factory()->admin()->create(['codigo' => 'A-001']);
}

/**
 * @param  list<list<mixed>>  $filas
 * @param  list<string>  $encabezado
 */
function xlsxPuestos(array $filas, array $encabezado = ENCABEZADO_PUESTOS, string $nombre = 'puestos.xlsx'): UploadedFile
{
    return new UploadedFile(libroXlsx(['Hoja1' => [$encabezado, ...$filas]]), $nombre, null, null, true);
}

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function importarPuestos(Usuario $como, UploadedFile $archivo, array $datos = []): TestResponse
{
    return ingresarComo($como)->from(route('listas.index'))->post(route('puestos.importar'), ['archivo' => $archivo, ...$datos]);
}

/** @return array<string, mixed> */
function revisarPuestos(Usuario $como, UploadedFile $archivo): array
{
    $revision = flashInertia(importarPuestos($como, $archivo)->assertSessionHasNoErrors(), 'importacion_puestos');

    return is_array($revision) ? $revision : [];
}

describe('RF-LIS-08 Vista previa', function () {
    it('clasifica las filas: 2 nuevos, 3 mesas a actualizar, 2 sin cambios y 6 con error, sin guardar nada', function () {
        $admin = escenarioPuestos();
        $revision = revisarPuestos($admin, xlsxPuestos(FILAS_PUESTOS));

        expect($revision)->toMatchArray([
            'total' => 13, 'nuevos' => 2, 'actualizar' => 3, 'sin_cambios' => 2, 'total_errores' => 6, 'a_guardar' => 5,
        ])->and($revision['lista_nuevos'])->toBe([
            ['fila' => 6, 'puesto' => 'Colegio Nuevo', 'municipio' => 'Granada (Meta)', 'mesas' => 5],
            ['fila' => 7, 'puesto' => 'Coliseo Municipal', 'municipio' => 'San Martín (Meta)', 'mesas' => null],
        ])->and($revision['lista_actualizar'])->toBe([
            ['fila' => 2, 'puesto' => 'Colegio Central', 'municipio' => 'San Martín (Meta)', 'antes' => 6, 'despues' => 8],
            ['fila' => 4, 'puesto' => 'Cerrado', 'municipio' => 'San Martín (Meta)', 'antes' => 3, 'despues' => 4],
            ['fila' => 14, 'puesto' => 'Colegio Simón Bolívar', 'municipio' => 'San Martín (Meta)', 'antes' => 4, 'despues' => 5],
        ])->and(Puesto::query()->count())->toBe(5)
            ->and(Puesto::query()->where('nombre', 'Colegio Central')->value('mesas'))->toBe(6);
    });

    it('los errores dicen la fila y solo el primer motivo de cada una', function () {
        $admin = escenarioPuestos();

        expect(revisarPuestos($admin, xlsxPuestos(FILAS_PUESTOS))['errores'])->toBe([
            ['fila' => 8, 'municipio' => 'Ciudad Inventada', 'puesto' => 'Escuela', 'mensaje' => 'el municipio "Ciudad Inventada" no existe'],
            ['fila' => 9, 'municipio' => 'San Martín', 'puesto' => 'Otro Puesto', 'mensaje' => 'las mesas deben ser un número entero de 1 a 500'],
            ['fila' => 10, 'municipio' => 'San Martín', 'puesto' => '', 'mensaje' => 'falta Puesto de votación'],
            ['fila' => 11, 'municipio' => 'San Martín', 'puesto' => 'COLISEO MUNICIPAL', 'mensaje' => 'el puesto "COLISEO MUNICIPAL" de San Martín está repetido en el archivo (fila 7)'],
            ['fila' => 12, 'municipio' => '', 'puesto' => 'Algún Puesto', 'mensaje' => 'falta Municipio'],
            ['fila' => 13, 'municipio' => 'San Martín', 'puesto' => 'Escuela Sur', 'mensaje' => 'las mesas deben ser un número entero de 1 a 500'],
        ]);
    });

    it('un nombre de más de 100 caracteres es un error', function () {
        $admin = escenarioPuestos();

        expect(revisarPuestos($admin, xlsxPuestos([['', 'San Martín', str_repeat('a', 101), '']]))['errores'][0]['mensaje'])
            ->toBe('el puesto debe tener hasta 100 caracteres');
    });

    it('la fila con error no ocupa el puesto: la siguiente con el mismo puesto es válida', function () {
        $admin = escenarioPuestos();

        expect(revisarPuestos($admin, xlsxPuestos([
            ['', 'San Martín', 'Escuela Este', '900'],
            ['', 'San Martín', 'Escuela Este', '3'],
        ])))->toMatchArray(['nuevos' => 1, 'total_errores' => 1]);
    });

    it('el municipio se busca con el departamento si viene; si no existe en él, es un error', function () {
        $admin = escenarioPuestos();
        Municipio::query()->firstOrCreate(['departamento' => 'Cesar', 'nombre' => 'San Martín']);

        $revision = revisarPuestos($admin, xlsxPuestos([
            ['Cesar', 'San Martín', 'Colegio Central', '2'],
            ['Antioquia', 'Granada', 'Escuela', '2'],
            ['', 'San Martín', 'Colegio Central', '9'],
        ]));

        expect($revision['lista_nuevos'][0]['municipio'])->toBe('San Martín (Cesar)')
            ->and($revision['errores'][0]['mensaje'])->toBe('el municipio "Granada" no existe en el departamento "Antioquia"')
            // Sin departamento, entre homónimos gana el predeterminado (RN-13).
            ->and($revision['lista_actualizar'][0]['municipio'])->toBe('San Martín (Meta)');
    });

    it('las mesas guardadas por Excel como número se leen bien', function () {
        $admin = escenarioPuestos();

        expect(revisarPuestos($admin, xlsxPuestos([['Meta', 'San Martín', 'Colegio Central', 12.0]]))['lista_actualizar'][0]['despues'])
            ->toBe(12);
    });

    it('lee el archivo de la Registraduría: "Nombre puesto" gana sobre "Puesto" (el código) y sobran columnas', function () {
        $admin = escenarioPuestos();
        $archivo = xlsxPuestos(
            [['META', 'SAN MARTIN', '01', 'COLEGIO CENTRAL', 'CALLE 5', '7']],
            ['DEPARTAMENTO', 'MUNICIPIO', 'PUESTO', 'NOMBRE PUESTO', 'DIRECCION', 'MESAS'],
        );

        expect(revisarPuestos($admin, $archivo)['lista_actualizar'])->toBe([
            ['fila' => 2, 'puesto' => 'Colegio Central', 'municipio' => 'San Martín (Meta)', 'antes' => 6, 'despues' => 7],
        ]);
    });

    it('sin la columna de mesas solo se agregan nombres', function () {
        $admin = escenarioPuestos();

        expect(revisarPuestos($admin, xlsxPuestos([['San Martín', 'Colegio Central'], ['San Martín', 'Escuela Oeste']], ['Municipio', 'Puesto']))
        )->toMatchArray(['nuevos' => 1, 'actualizar' => 0, 'sin_cambios' => 1]);
    });

    it('el mismo contenido en CSV da las mismas cifras', function () {
        $admin = escenarioPuestos();
        $texto = implode("\r\n", array_map(fn (array $fila) => implode(';', $fila), [ENCABEZADO_PUESTOS, ...FILAS_PUESTOS]))."\r\n";
        $csv = new UploadedFile(archivoTemporal($texto), 'puestos.csv', null, null, true);

        expect(revisarPuestos($admin, $csv))->toMatchArray([
            'total' => 13, 'nuevos' => 2, 'actualizar' => 3, 'sin_cambios' => 2, 'total_errores' => 6,
        ]);
    });

    it('lee la primera hoja que tiene las columnas, aunque antes venga un resumen', function () {
        $admin = escenarioPuestos();
        $libro = libroXlsx([
            'Resumen por municipio' => [['Puestos y mesas de votación del Meta'], [], ['Cód.', 'Municipio', 'Total puestos'], ['001', 'San Martín', '=COUNTIF(A:A,1)']],
            'Puestos de votación' => [
                ['Cód. municipio', 'Municipio', 'Zona', 'Cód. puesto', 'Nombre del puesto', 'Tipo', 'Mesas'],
                ['350', 'San Martín', '00', '01', 'COLEGIO CENTRAL', 'Urbano', '9'],
                ['350', 'San Martín', '99', '05', 'ESCUELA LA CAÑADA', 'Rural', '2'],
            ],
            'Listado mesa a mesa' => [['Municipio', 'Nombre del puesto', 'Mesa'], ['San Martín', 'COLEGIO CENTRAL', '1']],
        ]);

        expect(revisarPuestos($admin, new UploadedFile($libro, 'divipol.xlsx', null, null, true)))->toMatchArray([
            'total' => 2, 'nuevos' => 1, 'actualizar' => 1, 'total_errores' => 0,
        ]);
    });

    it('si ninguna hoja tiene las columnas, el error es el de la primera', function () {
        $admin = escenarioPuestos();
        $libro = libroXlsx(['Resumen' => [['Título'], ['Municipio', 'Total']], 'Otra' => [['Puesto', 'Mesas'], ['Escuela', '2']]]);

        importarPuestos($admin, new UploadedFile($libro, 'resumen.xlsx', null, null, true))
            ->assertSessionHasErrors(['archivo' => 'Faltan las columnas: Municipio, Puesto de votación. Use la plantilla de Excel.']);
    });

    it('ignora las filas sin municipio ni puesto, como la de totales', function () {
        $admin = escenarioPuestos();

        expect(revisarPuestos($admin, xlsxPuestos([
            ['Meta', 'San Martín', 'Escuela Oeste', '3'],
            ['TOTAL META', '', '', '=SUM(D2:D2)'],
        ])))->toMatchArray(['total' => 1, 'nuevos' => 1, 'total_errores' => 0]);
    });

    it('reconoce los nombres alternos de municipios: San Martín de los Llanos y Uribe', function () {
        $admin = escenarioPuestos();
        Municipio::query()->firstOrCreate(['departamento' => 'Meta', 'nombre' => 'La Uribe']);

        expect(array_column(revisarPuestos($admin, xlsxPuestos([
            ['Meta', 'San Martin de los Llanos', 'Escuela Oeste', '3'],
            ['Meta', 'Uribe', 'IE La Uribe', '4'],
            ['', 'URIBE', 'Escuela Rural', '1'],
        ]))['lista_nuevos'], 'municipio'))->toBe(['San Martín (Meta)', 'La Uribe (Meta)', 'La Uribe (Meta)']);
    });

    it('si faltan columnas obligatorias, las nombra', function () {
        $admin = escenarioPuestos();

        importarPuestos($admin, xlsxPuestos([['Meta', '3']], ['Departamento', 'Mesas']))
            ->assertSessionHasErrors(['archivo' => 'Faltan las columnas: Municipio, Puesto de votación. Use la plantilla de Excel.']);
    });

    it('rechaza un archivo sin filas debajo del encabezado', function () {
        $admin = escenarioPuestos();

        importarPuestos($admin, xlsxPuestos([]))
            ->assertSessionHasErrors(['archivo' => 'El archivo no tiene filas debajo del encabezado.']);
    });
});

describe('RF-LIS-08 Guardar', function () {
    it('crea los nuevos y cambia solo las mesas de los existentes, y lo audita una vez', function () {
        $admin = escenarioPuestos();

        importarPuestos($admin, xlsxPuestos(FILAS_PUESTOS), ['guardar' => true])->assertSessionHasNoErrors()->assertRedirect(route('listas.index'));

        $mesas = fn (string $nombre) => Puesto::query()->where('nombre', $nombre)->value('mesas');
        $cerrado = Puesto::query()->where('nombre', 'Cerrado')->firstOrFail();

        expect(Puesto::query()->count())->toBe(7)
            ->and($mesas('Colegio Central'))->toBe(8)
            ->and($mesas('Colegio Simón Bolívar'))->toBe(5)
            ->and($mesas('Escuela Norte'))->toBeNull()
            ->and($cerrado->mesas)->toBe(4)
            ->and($cerrado->activo)->toBeFalse()
            ->and(Puesto::query()->where('nombre', 'Colegio Nuevo')->where('municipio_id', granada()->id)->where('activo', true)->value('mesas'))->toBe(5)
            ->and(Puesto::query()->where('nombre', 'Coliseo Municipal')->where('municipio_id', sanMartin()->id)->exists())->toBeTrue()
            ->and(detallesDeAuditoria('puestos_importados'))->toBe(['2 nuevos y 3 con mesas actualizadas desde puestos.xlsx (6 con error)'])
            ->and(detallesDeAuditoria('lista_editada'))->toBe([])
            ->and(flashInertia(importarPuestos($admin, xlsxPuestos([['', 'San Martín', 'Otro Nuevo', '']]), ['guardar' => true]), 'toast'))
            ->toBe(['tipo' => 'exito', 'mensaje' => '1 puesto(s) nuevo(s) y 0 con mesas actualizadas']);
    });

    it('al guardar devuelve las cifras para la pantalla', function () {
        $admin = escenarioPuestos();

        expect(flashInertia(importarPuestos($admin, xlsxPuestos(FILAS_PUESTOS), ['guardar' => true]), 'importacion_puestos'))
            ->toBe(['creados' => 2, 'actualizados' => 3]);
    });

    it('repetir el mismo archivo no cambia nada: no hay puestos para guardar', function () {
        $admin = escenarioPuestos();
        importarPuestos($admin, xlsxPuestos(FILAS_PUESTOS), ['guardar' => true])->assertSessionHasNoErrors();

        expect(revisarPuestos($admin, xlsxPuestos(FILAS_PUESTOS)))->toMatchArray(['nuevos' => 0, 'actualizar' => 0, 'sin_cambios' => 7, 'a_guardar' => 0]);

        importarPuestos($admin, xlsxPuestos(FILAS_PUESTOS), ['guardar' => true])
            ->assertSessionHasErrors(['archivo' => 'No hay puestos para guardar.']);
        expect(Puesto::query()->count())->toBe(7)
            ->and(detallesDeAuditoria('puestos_importados'))->toHaveCount(1);
    });

    it('el soporte también carga puestos', function () {
        escenarioPuestos();

        importarPuestos(Usuario::factory()->soporte()->create(), xlsxPuestos([['', 'San Martín', 'Escuela Oeste', '3']]), ['guardar' => true])
            ->assertSessionHasNoErrors();

        expect(Puesto::query()->where('nombre', 'Escuela Oeste')->value('mesas'))->toBe(3);
    });

    it('solo el admin carga puestos', function (string $rol) {
        escenarioPuestos();

        importarPuestos(Usuario::factory()->{$rol}()->create(), xlsxPuestos([['', 'San Martín', 'Escuela Oeste', '3']]), ['guardar' => true])
            ->assertForbidden();
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('puestos.plantilla'))->assertForbidden();

        expect(Puesto::query()->count())->toBe(5);
    })->with(['coordinador', 'lider', 'testigo', 'encuestador']);

    it('pide el archivo', function () {
        ingresarComo(escenarioPuestos())->from(route('listas.index'))->post(route('puestos.importar'), [])
            ->assertSessionHasErrors('archivo');
    });
});

describe('RF-LIS-08 Plantilla', function () {
    it('trae los puestos activos con su municipio y mesas, y las instrucciones', function () {
        $admin = escenarioPuestos();

        $respuesta = ingresarComo($admin)->get(route('puestos.plantilla'))->assertOk();
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla').'.xlsx';
        file_put_contents($ruta, $respuesta->streamedContent());
        $libro = leerLibro($ruta);

        expect($respuesta->headers->get('Content-Disposition'))->toBe('attachment; filename=plantilla-puestos.xlsx')
            ->and(array_keys($libro))->toBe(['Puestos', 'Instrucciones'])
            ->and($libro['Puestos'])->toBe([
                ['Departamento', 'Municipio', 'Puesto de votación', 'Número de mesas'],
                ['Meta', 'Granada', 'I.E. Granada', 10],
                ['Meta', 'San Martín', 'Colegio Central', 6],
                ['Meta', 'San Martín', 'Colegio Simón Bolívar', 4],
                ['Meta', 'San Martín', 'Escuela Norte'],
            ])
            ->and($libro['Instrucciones'][0])->toBe(['#', 'Instrucción'])
            ->and($libro['Instrucciones'][3])->toBe([3, 'Departamento: solo hace falta si el municipio no es San Martín (Meta) y su nombre se repite en otro departamento.'])
            ->and(count($libro['Instrucciones']))->toBe(5);
    });

    it('la plantilla descargada se puede volver a subir sin cambios', function () {
        $admin = escenarioPuestos();
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla').'.xlsx';
        file_put_contents($ruta, ingresarComo($admin)->get(route('puestos.plantilla'))->streamedContent());

        expect(revisarPuestos($admin, new UploadedFile($ruta, 'plantilla-puestos.xlsx', null, null, true)))
            ->toMatchArray(['total' => 4, 'sin_cambios' => 4, 'a_guardar' => 0, 'total_errores' => 0]);
    });
});
