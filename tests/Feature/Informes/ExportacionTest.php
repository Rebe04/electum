<?php

declare(strict_types=1);

use App\Events\ExportacionGenerada;
use App\Models\Auditoria;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  array<string, mixed>  $filtros
 * @return TestResponse<Response>
 */
function exportar(Usuario $como, string $tipo, array $filtros = []): TestResponse
{
    return ingresarComo($como)->get(route('exportar', ['tipo' => $tipo, ...$filtros]));
}

/**
 * Descarga y lee el libro: nombre de hoja => filas.
 *
 * @param  TestResponse<Response>  $respuesta
 * @return array<string, list<array<int, mixed>>>
 */
function libroDescargado(TestResponse $respuesta): array
{
    $respuesta->assertOk();
    $ruta = tempnam(sys_get_temp_dir(), 'exportado').'.xlsx';
    file_put_contents($ruta, $respuesta->streamedContent());

    return leerLibro($ruta);
}

describe('RF-INF-04 Exportar a Excel', function () {
    it('la exportación completa del coordinador trae sus 8 hojas, sin "Por coordinador" (escenario I)', function () {
        $e = escenarioInformes();
        $respuesta = exportar($e['usuarios']['C-001'], 'completo');
        $libro = libroDescargado($respuesta);

        expect(array_keys($libro))->toBe(['Base', 'Por municipio', 'Por barrio', 'Por puesto', 'Por mesa', 'Por líder', 'Duplicados', 'Sin mesa'])
            // Título, fila vacía y encabezado: los datos empiezan en la fila 4.
            ->and(array_map(fn (array $filas) => count($filas) - 3, $libro))->toBe([
                'Base' => 4, 'Por municipio' => 1, 'Por barrio' => 2, 'Por puesto' => 1, 'Por mesa' => 4,
                'Por líder' => 4, 'Duplicados' => 1, 'Sin mesa' => 1,
            ])
            ->and($respuesta->headers->get('Content-Disposition'))->toBe('attachment; filename=referenciados-completo-2026-10-17.xlsx')
            ->and(detallesDeAuditoria('exportacion'))->toBe(['completo: 18 filas; sin filtros']);
    });

    it('cada hoja lleva el título con la campaña, la fecha local y quién la generó', function () {
        $e = escenarioInformes();
        config(['app.name' => 'Campaña Prueba']);

        $libro = libroDescargado(exportar($e['usuarios']['A-001'], 'municipios'));

        expect($libro)->toBe(['Por municipio' => [
            ['Personas por municipio de votación — Campaña Prueba — generado 2026-10-17 15:00 por A-001'],
            [],
            ['Departamento', 'Municipio', 'Personas', 'Registros', 'Sin mesa'],
            ['Meta', 'San Martín', 3, 4, 1],
            ['Meta', 'Granada', 2, 2, 1],
        ]]);
    });

    it('el administrador exporta también "Por coordinador"', function () {
        $e = escenarioInformes();

        expect(array_keys(libroDescargado(exportar($e['usuarios']['A-001'], 'completo'))))->toContain('Por coordinador');
    });

    it('la Base trae una fila por registro contado con su líder, coordinador y si es duplicado', function () {
        $e = escenarioInformes();
        $r1 = $e['r'][1];

        $base = libroDescargado(exportar($e['usuarios']['A-001'], 'base'))['Base'];

        expect($base[2])->toBe(['Nombre completo', 'Cédula', 'Teléfono', 'Departamento', 'Municipio de votación', 'Puesto de votación', 'Mesa', 'Barrio / vereda', 'Código líder', 'Líder', 'Coordinador', 'Duplicado', 'Fecha de registro'])
            ->and(count($base) - 3)->toBe(6)
            ->and($base[3])->toBe(['Rosa Vega', '400', $e['r'][6]->telefono, 'Meta', 'San Martín', 'Colegio Central', '2', 'La Esperanza', 'C-001', 'Carla Gómez', '', '', '2026-10-07 15:00:00'])
            ->and($base[5])->toBe(['María López', '100', $r1->telefono, 'Meta', 'San Martín', 'Colegio Central', '1', 'Centro', 'L-001', 'Ana Pérez', 'C-001 - Carla Gómez', 'Sí', '2026-10-17 08:00:00']);
    });

    it('respeta los filtros y los audita con valores legibles', function () {
        $e = escenarioInformes();

        $libro = libroDescargado(exportar($e['usuarios']['A-001'], 'municipios', [
            'municipio' => $e['granada']->id, 'lider' => $e['usuarios']['L-003']->id,
        ]));

        expect(array_slice($libro['Por municipio'], 3))->toBe([['Meta', 'Granada', 2, 2, 1]])
            ->and(detallesDeAuditoria('exportacion'))->toBe(['municipios: 1 filas; filtros: municipio=Granada (Meta), líder=L-003']);
    });

    it('audita todos los filtros en el orden de la spec', function () {
        $e = escenarioInformes();

        libroDescargado(exportar($e['usuarios']['A-001'], 'barrios', [
            'coordinador' => $e['usuarios']['C-001']->id, 'puesto' => $e['puesto']->id, 'barrio' => $e['centro']->id,
        ]));

        expect(detallesDeAuditoria('exportacion'))->toBe(['barrios: 1 filas; filtros: barrio=Centro, puesto=Colegio Central, coordinador=C-001']);
    });

    it('anuncia el evento ExportacionGenerada al terminar la descarga', function () {
        $e = escenarioInformes();
        Event::fake([ExportacionGenerada::class]);

        libroDescargado(exportar($e['usuarios']['C-001'], 'sin_mesa'));

        Event::assertDispatched(ExportacionGenerada::class, fn (ExportacionGenerada $evento) => $evento->usuario->is($e['usuarios']['C-001'])
            && $evento->detalle === 'sin_mesa: 1 filas; sin filtros');
    });

    it('un texto que empieza por "=" se exporta como texto, nunca como fórmula', function () {
        $e = escenarioInformes();
        Referido::factory()->de($e['usuarios']['L-001'])->sinMesa()->create(['nombre_completo' => '=HYPERLINK("http://x.example","clic")']);

        $sinMesa = libroDescargado(exportar($e['usuarios']['A-001'], 'sin_mesa'))['Sin mesa'];

        expect(array_column($sinMesa, 0))->toContain('=HYPERLINK("http://x.example","clic")');
    });

    it('el líder no exporta', function () {
        $e = escenarioInformes();

        exportar($e['usuarios']['L-001'], 'completo')->assertForbidden();
        exportar($e['usuarios']['L-001'], 'municipios')->assertForbidden();
    });

    it('un tipo inexistente o no permitido para el rol no existe (404)', function (string $codigo, string $tipo) {
        $e = escenarioInformes();

        exportar($e['usuarios'][$codigo], $tipo)->assertNotFound();
    })->with([
        'inventado' => ['A-001', 'inventado'],
        'resumen' => ['A-001', 'resumen'],
        'coordinador en por coordinador' => ['C-001', 'coordinadores'],
    ]);

    it('el soporte exporta como un administrador y queda en la auditoría', function () {
        $e = escenarioInformes();
        $soporte = Usuario::factory()->soporte()->create();

        $libro = libroDescargado(exportar($soporte, 'municipios'));

        expect($libro['Por municipio'][0][0])->toEndWith('por SOPORTE')
            ->and(Auditoria::query()->where('accion', 'exportacion')->value('usuario_id'))->toBe($soporte->id);
    });

    it('limita las descargas por usuario: 10 por minuto', function () {
        $e = escenarioInformes();

        foreach (range(1, 10) as $n) {
            libroDescargado(exportar($e['usuarios']['A-001'], 'barrios'));
        }

        exportar($e['usuarios']['A-001'], 'barrios')->assertTooManyRequests();
        libroDescargado(exportar($e['usuarios']['C-001'], 'barrios'));
    });

    it('una descarga a la vez por usuario', function () {
        $e = escenarioInformes();
        $admin = $e['usuarios']['A-001'];

        $primera = exportar($admin, 'completo')->assertOk();
        exportar($admin, 'barrios')->assertTooManyRequests();
        exportar($e['usuarios']['C-001'], 'barrios')->assertOk();

        // Al terminar la primera se puede volver a descargar.
        $primera->streamedContent();
        libroDescargado(exportar($admin, 'barrios'));
    });
});
