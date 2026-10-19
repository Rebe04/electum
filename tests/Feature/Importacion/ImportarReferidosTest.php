<?php

declare(strict_types=1);

use App\Events\ReferidosImportados;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

const ENCABEZADO_PLANTILLA = ['Nombre completo', 'Cédula', 'Teléfono', 'Departamento', 'Municipio', 'Puesto de votación', 'Mesa', 'Barrio o vereda'];

/** Filas del escenario P (doc 08 §7), desde la fila 2; la 8 está vacía. */
const FILAS_ESCENARIO_P = [
    ['Ana María Ruiz', '333', '3001112233', '', 'San Martín', 'Colegio Central', '1', 'Centro'],
    ['Pedro Gómez Paz', '444', '3001112234', 'Meta', 'Granada', 'Escuela Rural', '', 'Centro'],
    ['Luis Torres Mesa', '222', '3001112235', '', 'san martin', 'colegio central', '2', 'centro'],
    ['Rosa Díaz Leal', '111', '3001112236', '', 'San Martín', 'Colegio Central', '', 'Centro'],
    ['Juan Paz Ruiz', '12', '3001112237', '', 'San Martín', 'Colegio Central', '', 'Centro'],
    ['Marta Ríos Gil', '555', '3001112238', '', 'San Martín', 'Colegio Norte', '', 'Centro'],
    [],
    ['Ana María Ruiz', '333', '3001112233', '', 'San Martín', 'Colegio Central', '1', 'Centro'],
    ['Sofía Vega Ruiz', '666', '', '', 'San Martín', 'Colegio Central', '', 'Barrio Nuevo'],
];

/**
 * Catálogo y registros previos del escenario P.
 *
 * @return array<string, Usuario>
 */
function escenarioImportacion(): array
{
    $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id]);
    granada();
    $centro = Barrio::factory()->create(['nombre' => 'Centro']);
    // Cubarral tiene sus barrios; Granada no, así que allí el barrio se escribe a mano.
    $cubarral = Municipio::query()->firstOrCreate(['departamento' => 'Meta', 'nombre' => 'Cubarral']);
    Barrio::factory()->de($cubarral)->create(['nombre' => 'El Bosque']);
    Puesto::factory()->create(['nombre' => 'Coliseo', 'municipio_id' => $cubarral->id]);
    $c1 = Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);
    $l1 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-001']);
    $l2 = Usuario::factory()->lider()->create(['codigo' => 'L-002']);
    $lugar = ['municipio_id' => sanMartin()->id, 'puesto_id' => $puesto->id, 'barrio_id' => $centro->id];
    Referido::factory()->de($l1)->create(['cedula' => '111', ...$lugar]);
    Referido::factory()->de($l2)->create(['cedula' => '222', ...$lugar]);

    return ['c1' => $c1, 'l1' => $l1, 'l2' => $l2, 'admin' => Usuario::factory()->admin()->create()];
}

/** @param  list<list<string>>  $filas */
function xlsxSubido(array $filas, string $nombre = 'prueba.xlsx'): UploadedFile
{
    return new UploadedFile(libroXlsx(['Referidos' => [ENCABEZADO_PLANTILLA, ...$filas]]), $nombre, null, null, true);
}

/** @param  list<list<string>>  $filas */
function csvSubido(array $filas, string $codificacion = 'UTF-8', string $nombre = 'prueba.csv'): UploadedFile
{
    $texto = implode("\r\n", array_map(fn (array $fila) => implode(';', $fila), [ENCABEZADO_PLANTILLA, ...$filas]))."\r\n";

    return new UploadedFile(archivoTemporal(mb_convert_encoding($texto, $codificacion, 'UTF-8')), $nombre, null, null, true);
}

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function importar(Usuario $como, UploadedFile $archivo, array $datos = []): TestResponse
{
    return ingresarComo($como)->from(route('referidos.index'))->post(route('importacion.store'), ['archivo' => $archivo, ...$datos]);
}

/**
 * Vista previa que deja la importación (flash `importacion`).
 *
 * @param  array<string, mixed>  $datos
 * @return array<string, mixed>
 */
function revisar(Usuario $como, UploadedFile $archivo, array $datos = []): array
{
    $respuesta = importar($como, $archivo, $datos)->assertSessionHasNoErrors();
    $revision = flashInertia($respuesta, 'importacion');

    return is_array($revision) ? $revision : [];
}

describe('RF-IMP-04 Vista previa (escenario P)', function () {
    it('clasifica las filas: 8, 2 nuevas, 1 de otro líder, 1 ya registrada y 4 con error', function () {
        $u = escenarioImportacion();
        $revision = revisar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P));

        expect($revision)->toMatchArray([
            'total' => 8, 'nuevos' => 2, 'duplicados' => 1, 'ya_registrados' => 1, 'total_errores' => 4, 'a_guardar' => 2,
        ])->and(array_column($revision['muestra'], 'fila'))->toBe([2, 3])
            ->and(array_column($revision['lista_duplicados'], 'cedula'))->toBe(['222'])
            ->and(array_column($revision['lista_ya_registrados'], 'cedula'))->toBe(['111'])
            ->and(Referido::query()->count())->toBe(2);
    });

    it('los errores dicen la fila y solo el primer motivo de cada una', function () {
        $u = escenarioImportacion();

        expect(revisar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P))['errores'])->toBe([
            ['fila' => 6, 'cedula' => '12', 'nombre' => 'Juan Paz Ruiz', 'mensaje' => 'la cédula debe tener entre 3 y 11 dígitos'],
            ['fila' => 7, 'cedula' => '555', 'nombre' => 'Marta Ríos Gil', 'mensaje' => 'el puesto "Colegio Norte" no está en la lista de puestos de San Martín'],
            ['fila' => 9, 'cedula' => '333', 'nombre' => 'Ana María Ruiz', 'mensaje' => 'la cédula 333 está repetida en el archivo (fila 2)'],
            ['fila' => 10, 'cedula' => '666', 'nombre' => 'Sofía Vega Ruiz', 'mensaje' => 'falta Teléfono'],
        ]);
    });

    it('con "Cargarlo marcado como duplicado" se guardarían 3', function () {
        $u = escenarioImportacion();

        expect(revisar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['duplicados' => 'marcar'])['a_guardar'])->toBe(3);
    });

    it('la muestra trae el lugar resuelto: puesto de la lista o escrito', function () {
        $u = escenarioImportacion();

        expect(revisar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P))['muestra'])->toBe([
            ['fila' => 2, 'nombre' => 'Ana María Ruiz', 'cedula' => '333', 'telefono' => '3001112233', 'municipio' => 'San Martín (Meta)', 'puesto' => 'Colegio Central', 'mesa' => '1', 'barrio' => 'Centro'],
            ['fila' => 3, 'nombre' => 'Pedro Gómez Paz', 'cedula' => '444', 'telefono' => '3001112234', 'municipio' => 'Granada (Meta)', 'puesto' => 'Escuela Rural', 'mesa' => null, 'barrio' => 'Centro'],
        ]);
    });

    it('el mismo contenido en CSV con ; (UTF-8 o Windows-1252) da las mismas cifras', function (string $codificacion) {
        $u = escenarioImportacion();

        expect(revisar($u['l1'], csvSubido(FILAS_ESCENARIO_P, $codificacion)))->toMatchArray([
            'total' => 8, 'nuevos' => 2, 'duplicados' => 1, 'ya_registrados' => 1, 'total_errores' => 4,
        ]);
    })->with(['UTF-8' => ['UTF-8'], 'Windows-1252' => ['Windows-1252']]);
});

describe('RF-IMP-04 Validación por fila', function () {
    it('cada motivo de error', function (array $fila, string $mensaje) {
        $u = escenarioImportacion();
        $base = ['Persona De Prueba', '7777', '3001234567', '', 'San Martín', 'Colegio Central', '', 'Centro'];

        /** @var list<string> $conCambio */
        $conCambio = array_values(array_replace($base, $fila));

        expect(revisar($u['l1'], xlsxSubido([$conCambio]))['errores'][0]['mensaje'] ?? null)->toBe($mensaje);
    })->with([
        'falta nombre' => [[0 => ''], 'falta Nombre completo'],
        'nombre corto' => [[0 => 'Ana'], 'el nombre debe tener entre 5 y 120 caracteres'],
        'falta cédula' => [[1 => ''], 'falta Cédula'],
        'cédula solo de signos' => [[1 => '---'], 'falta Cédula'],
        'cédula con letras' => [[1 => '12a45'], 'la cédula solo puede tener números'],
        'cédula larga' => [[1 => '123456789012'], 'la cédula debe tener entre 3 y 11 dígitos'],
        'teléfono corto' => [[2 => '300123'], 'el teléfono debe tener entre 7 y 10 dígitos'],
        'teléfono con letras' => [[2 => '300abc4567'], 'el teléfono solo puede tener números'],
        'falta municipio' => [[4 => ''], 'falta Municipio'],
        'municipio inexistente' => [[4 => 'Springfield'], 'el municipio "Springfield" no existe'],
        'municipio en otro departamento' => [[3 => 'Antioquia', 4 => 'San Martín'], 'el municipio "San Martín" no existe en el departamento "Antioquia"'],
        'falta puesto' => [[5 => ''], 'falta Puesto de votación'],
        'mesa larga' => [[6 => '12345678901'], 'la mesa no puede tener más de 10 caracteres'],
        'falta barrio' => [[7 => ''], 'falta Barrio o vereda'],
        'barrio inexistente' => [[7 => 'Barrio Nuevo'], 'el barrio o vereda "Barrio Nuevo" no está en la lista de barrios de San Martín'],
        'barrio de otro municipio' => [[7 => 'El Bosque'], 'el barrio o vereda "El Bosque" no está en la lista de barrios de San Martín'],
        'barrio escrito corto (municipio sin barrios)' => [[4 => 'Granada', 5 => 'Escuela Rural', 7 => 'Es'], 'el barrio o vereda debe tener entre 3 y 100 caracteres'],
    ]);

    it('el barrio se busca en la lista del municipio y, si el municipio no tiene barrios, se guarda escrito', function () {
        $u = escenarioImportacion();
        $bosque = Barrio::query()->where('nombre', 'El Bosque')->sole();

        ingresarComo($u['l1'])->from(route('referidos.index'))->post(route('importacion.store'), [
            'archivo' => xlsxSubido([
                ['Persona De Prueba', '7777', '3001234567', '', 'Cubarral', 'Coliseo', '', 'el bosque'],
                ['Otra Persona Más', '8888', '3001234568', '', 'Granada', 'Escuela Rural', '', '  Vereda   Alta '],
            ]),
            'guardar' => '1',
            'autorizacion_datos' => '1',
        ])->assertSessionHasNoErrors();

        expect(Referido::query()->where('cedula', '7777')->sole()->only(['barrio_id', 'barrio_texto']))->toBe(['barrio_id' => $bosque->id, 'barrio_texto' => null])
            ->and(Referido::query()->where('cedula', '8888')->sole()->only(['barrio_id', 'barrio_texto']))->toBe(['barrio_id' => null, 'barrio_texto' => 'Vereda Alta']);
    });

    it('normaliza cédula, teléfono y textos como al registrar', function () {
        $u = escenarioImportacion();

        $muestra = revisar($u['l1'], xlsxSubido([['  Ana   María  Pérez ', '1.234.567', '+57 300 123 4567', '', 'SAN MARTÍN', 'colegio  central', ' 4 ', 'CENTRO']]))['muestra'][0];

        expect($muestra)->toMatchArray(['nombre' => 'Ana María Pérez', 'cedula' => '1234567', 'telefono' => '3001234567', 'municipio' => 'San Martín (Meta)', 'puesto' => 'Colegio Central', 'mesa' => '4', 'barrio' => 'Centro']);
    });

    it('reconoce el municipio por su nombre alterno (San Martín de los Llanos)', function () {
        $u = escenarioImportacion();

        expect(revisar($u['l1'], xlsxSubido([['Persona De Prueba', '7777', '3001234567', 'Meta', 'San Martin de los Llanos', 'Colegio Central', '', 'Centro']]))['muestra'][0]['municipio'])
            ->toBe('San Martín (Meta)');
    });

    it('homónimos sin departamento: prefiere el predeterminado; si no está entre ellos, lo pide', function () {
        $u = escenarioImportacion();
        Municipio::factory()->create(['departamento' => 'Cesar', 'nombre' => 'San Martín']);
        Municipio::factory()->create(['departamento' => 'Antioquia', 'nombre' => 'Betania']);
        Municipio::factory()->create(['departamento' => 'Chocó', 'nombre' => 'Betania']);

        $revision = revisar($u['l1'], xlsxSubido([
            ['Persona Uno Prueba', '8881', '3001234567', '', 'San Martín', 'Colegio Central', '', 'Centro'],
            ['Persona Dos Prueba', '8882', '3001234567', '', 'Betania', 'Escuela', '', 'Centro'],
            ['Persona Tres Prueba', '8883', '3001234567', 'Choco', 'Betania', 'Escuela', '', 'Centro'],
        ]));

        expect(array_column($revision['muestra'], 'municipio'))->toBe(['San Martín (Meta)', 'Betania (Chocó)'])
            ->and($revision['errores'][0]['mensaje'])->toBe('hay varios municipios llamados "Betania"; agregue la columna Departamento');
    });

    it('una fila con otro error no ocupa la cédula', function () {
        $u = escenarioImportacion();

        $revision = revisar($u['l1'], xlsxSubido([
            ['Persona Uno Prueba', '9991', '', '', 'San Martín', 'Colegio Central', '', 'Centro'],
            ['Persona Dos Prueba', '9991', '3001234567', '', 'San Martín', 'Colegio Central', '', 'Centro'],
        ]));

        expect($revision['nuevos'])->toBe(1)->and($revision['errores'][0]['mensaje'])->toBe('falta Teléfono');
    });
});

describe('RF-IMP-03 Encabezados', function () {
    it('reconoce los alias, usa la primera columna repetida e ignora las demás', function () {
        $u = escenarioImportacion();
        $archivo = new UploadedFile(libroXlsx(['Hoja' => [
            [],
            ['Notas', 'NOMBRES Y APELLIDOS', 'C.C.', 'Celular', 'Ciudad', 'Lugar de votación', 'Sector', 'Cédula'],
            ['x', 'Persona De Prueba', '7777', '3001234567', 'San Martín', 'Colegio Central', 'Centro', '9999'],
        ]]), 'alias.xlsx', null, null, true);

        $muestra = revisar($u['l1'], $archivo)['muestra'];

        expect($muestra[0])->toMatchArray(['fila' => 3, 'cedula' => '7777', 'barrio' => 'Centro']);
    });

    it('sin las columnas obligatorias da un error claro', function () {
        $u = escenarioImportacion();
        $archivo = new UploadedFile(libroXlsx(['Hoja' => [['Nombre', 'Cédula', 'Barrio'], ['Persona', '123', 'Centro']]]), 'malo.xlsx', null, null, true);

        importar($u['l1'], $archivo)->assertSessionHasErrors([
            'archivo' => 'Faltan las columnas: Teléfono, Municipio, Puesto de votación. Use la plantilla de Excel.',
        ]);
    });

    it('rechaza un archivo sin filas de datos o con más de 5000', function () {
        $u = escenarioImportacion();
        $fila = ['Persona De Prueba', '7777', '3001234567', '', 'San Martín', 'Colegio Central', '', 'Centro'];

        importar($u['l1'], xlsxSubido([]))->assertSessionHasErrors(['archivo' => 'El archivo no tiene filas debajo del encabezado.']);
        importar($u['l1'], xlsxSubido(array_fill(0, 5001, $fila)))->assertSessionHasErrors(['archivo' => 'El archivo tiene más de 5000 filas. Divídalo en varios.']);
    });

    it('un .xls se rechaza en el campo del archivo', function () {
        $u = escenarioImportacion();
        $archivo = new UploadedFile(archivoTemporal("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1resto", 'xls'), 'viejo.xls', null, null, true);

        importar($u['l1'], $archivo)->assertSessionHasErrors('archivo');
    });
});

describe('RF-IMP-06 Guardar', function () {
    it('sin autorización de datos no guarda', function () {
        $u = escenarioImportacion();

        importar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['guardar' => true])->assertSessionHasErrors('autorizacion_datos');

        expect(Referido::query()->count())->toBe(2);
    });

    it('guarda los nuevos y el duplicado marcado: 3 registros a nombre de L-001, y lo audita', function () {
        $u = escenarioImportacion();

        $respuesta = importar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['guardar' => true, 'duplicados' => 'marcar', 'autorizacion_datos' => true])
            ->assertSessionHasNoErrors();

        expect(Referido::query()->where('lider_id', $u['l1']->id)->activos()->orderBy('cedula')->pluck('cedula')->all())->toBe(['111', '222', '333', '444'])
            ->and(Referido::query()->where('cedula', '333')->value('registrado_por'))->toBe($u['l1']->id)
            ->and(Referido::query()->where('cedula', '444')->value('puesto_id'))->toBeNull()
            ->and(Referido::query()->where('cedula', '444')->value('puesto_texto'))->toBe('Escuela Rural')
            ->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => '3 registros cargados'])
            ->and(flashInertia($respuesta, 'importacion'))->toBe(['guardados' => 3])
            ->and(detallesDeAuditoria('importacion'))->toBe(['3 registros desde prueba.xlsx a nombre de L-001 (4 con error, 1 duplicados marcados)'])
            ->and(detallesDeAuditoria('registro'))->toHaveCount(2);
    });

    it('con la autorización desactivada se guarda lo que se marcó', function (bool $marcada) {
        $u = escenarioImportacion();
        config(['campana.autorizacion_datos' => false]);

        importar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['guardar' => true, 'autorizacion_datos' => $marcada])->assertSessionHasNoErrors();

        expect(Referido::query()->where('cedula', '333')->value('autorizacion_datos'))->toBe($marcada);
    })->with(['sin marcar' => [false], 'marcada' => [true]]);

    it('sin marcar, el duplicado se omite y se audita así', function () {
        $u = escenarioImportacion();

        importar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['guardar' => true, 'autorizacion_datos' => true])->assertSessionHasNoErrors();

        expect(Referido::query()->where('lider_id', $u['l1']->id)->count())->toBe(3)
            ->and(detallesDeAuditoria('importacion'))->toBe(['2 registros desde prueba.xlsx a nombre de L-001 (4 con error, 1 duplicados omitidos)']);
    });

    it('anuncia el evento ReferidosImportados', function () {
        $u = escenarioImportacion();
        Event::fake([ReferidosImportados::class]);

        importar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['guardar' => true, 'autorizacion_datos' => true]);

        Event::assertDispatched(ReferidosImportados::class, fn (ReferidosImportados $e) => $e->usuario->is($u['l1']) && $e->guardados === 2);
    });

    it('repetir el mismo archivo después de guardar no duplica nada', function () {
        $u = escenarioImportacion();
        importar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['guardar' => true, 'duplicados' => 'marcar', 'autorizacion_datos' => true]);

        expect(revisar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['duplicados' => 'marcar']))->toMatchArray([
            'nuevos' => 0, 'duplicados' => 0, 'ya_registrados' => 4, 'total_errores' => 4, 'a_guardar' => 0,
        ]);
        importar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['guardar' => true, 'duplicados' => 'marcar', 'autorizacion_datos' => true])
            ->assertSessionHasErrors(['archivo' => 'No hay registros para guardar.']);
        expect(Referido::query()->count())->toBe(5);
    });
});

describe('RF-IMP-05 Líder destino', function () {
    it('el líder siempre carga a su nombre, aunque envíe otro líder', function () {
        $u = escenarioImportacion();

        importar($u['l1'], xlsxSubido(FILAS_ESCENARIO_P), ['lider_id' => $u['l2']->id, 'guardar' => true, 'autorizacion_datos' => true])->assertSessionHasNoErrors();

        expect(Referido::query()->where('lider_id', $u['l2']->id)->count())->toBe(1);
    });

    it('el coordinador carga a nombre de un líder suyo; por defecto, a su nombre', function () {
        $u = escenarioImportacion();

        expect(revisar($u['c1'], xlsxSubido(FILAS_ESCENARIO_P), ['lider_id' => $u['l1']->id])['ya_registrados'])->toBe(1)
            ->and(revisar($u['c1'], xlsxSubido(FILAS_ESCENARIO_P))['ya_registrados'])->toBe(0);

        importar($u['c1'], xlsxSubido(FILAS_ESCENARIO_P), ['lider_id' => $u['l1']->id, 'guardar' => true, 'autorizacion_datos' => true]);
        $guardado = Referido::query()->where('cedula', '333')->firstOrFail();

        expect($guardado->lider_id)->toBe($u['l1']->id)->and($guardado->registrado_por)->toBe($u['c1']->id);
    });

    it('un coordinador no carga a nombre de un líder ajeno', function () {
        $u = escenarioImportacion();

        importar($u['c1'], xlsxSubido(FILAS_ESCENARIO_P), ['lider_id' => $u['l2']->id])->assertSessionHasErrors('lider_id');
    });

    it('el destino no puede ser un testigo, un encuestador, un inactivo ni el soporte', function (Closure $destino) {
        $u = escenarioImportacion();

        importar($u['admin'], xlsxSubido(FILAS_ESCENARIO_P), ['lider_id' => $destino()])->assertSessionHasErrors('lider_id');
    })->with([
        'testigo' => [fn () => Usuario::factory()->testigo()->create()->id],
        'encuestador' => [fn () => Usuario::factory()->encuestador()->create()->id],
        'inactivo' => [fn () => Usuario::factory()->lider()->inactivo()->create()->id],
        'soporte' => [fn () => Usuario::factory()->soporte()->create()->id],
    ]);

    it('el soporte debe elegir un líder: nunca carga a su nombre', function () {
        $u = escenarioImportacion();
        $soporte = Usuario::factory()->soporte()->create();

        importar($soporte, xlsxSubido(FILAS_ESCENARIO_P))->assertSessionHasErrors('lider_id');
        expect(revisar($soporte, xlsxSubido(FILAS_ESCENARIO_P), ['lider_id' => $u['l1']->id])['ya_registrados'])->toBe(1);
    });
});

describe('Acceso y límites', function () {
    it('después de descargar la plantilla o un Excel, volver atrás regresa a la pantalla y no a la descarga', function (string $descarga) {
        $u = escenarioImportacion();
        $caso = ingresarComo($u['admin']);

        $caso->get(route('referidos.index'))->assertOk();
        $caso->get($descarga)->assertOk()->streamedContent();

        $caso->post(route('importacion.store'), ['archivo' => xlsxSubido(FILAS_ESCENARIO_P), 'lider_id' => $u['l1']->id])
            ->assertRedirect(route('referidos.index'));
    })->with([
        'plantilla' => [fn () => route('importacion.plantilla')],
        'exportación' => [fn () => route('exportar', ['tipo' => 'barrios'])],
    ]);

    it('el testigo y el encuestador no importan', function (string $rol) {
        escenarioImportacion();

        importar(Usuario::factory()->{$rol}()->create(), xlsxSubido(FILAS_ESCENARIO_P))->assertForbidden();
    })->with(['testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('valida el archivo: obligatorio y a lo más 9 MB', function () {
        $u = escenarioImportacion();

        ingresarComo($u['l1'])->from(route('referidos.index'))->post(route('importacion.store'), [])->assertSessionHasErrors('archivo');
        importar($u['l1'], UploadedFile::fake()->create('grande.xlsx', 9300))->assertSessionHasErrors('archivo');
    });

    it('limita las revisiones a 10 por minuto por usuario', function () {
        $u = escenarioImportacion();

        foreach (range(1, 10) as $n) {
            importar($u['l1'], csvSubido([['Persona De Prueba', '7777', '3001234567', '', 'San Martín', 'Colegio Central', '', 'Centro']]))->assertRedirect();
        }

        importar($u['l1'], csvSubido([]))->assertTooManyRequests();
    });
});
