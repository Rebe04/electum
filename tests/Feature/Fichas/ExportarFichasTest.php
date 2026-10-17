<?php

declare(strict_types=1);

use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Facades\Storage;

/** @return array<string, list<array<int, mixed>>> */
function fichasExportadas(Usuario $como): array
{
    $respuesta = ingresarComo($como)->get(route('usuarios.exportar'))->assertOk();
    $ruta = tempnam(sys_get_temp_dir(), 'fichas').'.xlsx';
    file_put_contents($ruta, $respuesta->streamedContent());

    expect($respuesta->headers->get('Content-Disposition'))->toBe('attachment; filename=lideres.xlsx');

    return leerLibro($ruta);
}

describe('RF-FIC-05 Exportar fichas', function () {
    it('el administrador exporta líderes y coordinadores: líderes primero, por código', function () {
        Storage::fake('local');
        $e = escenarioFichas();
        config(['app.name' => 'Campaña Prueba']);
        $e['l1']->forceFill([
            'cedula' => '1122334', 'telefono' => '3001234567', 'municipio_id' => sanMartin()->id, 'puesto_id' => $e['puesto']->id,
            'mesa' => '4', 'barrio_id' => $e['barrio']->id, 'foto' => 'fotos/lideres/x.jpg',
        ])->save();
        $e['l2']->forceFill(['activo' => false])->save();
        Referido::factory()->count(2)->de($e['l1'])->create();
        Referido::factory()->de($e['l1'])->descartado()->create();
        Usuario::factory()->encuestador()->create();
        Usuario::factory()->soporte()->create();

        $libro = fichasExportadas($e['admin']);

        expect(array_keys($libro))->toBe(['Líderes'])
            ->and($libro['Líderes'][0])->toBe(['Fichas de líderes y coordinadores — Campaña Prueba'])
            ->and($libro['Líderes'][2])->toBe(['Código', 'Nombre', 'Rol', 'Cédula', 'Teléfono', 'Departamento', 'Municipio de votación', 'Puesto', 'Mesa', 'Barrio / vereda', 'Coordinador', 'Registros', 'Foto', 'Estado'])
            ->and(array_slice($libro['Líderes'], 3))->toBe([
                ['L-001', 'Ana Pérez', 'Líder', '1122334', '3001234567', 'Meta', 'San Martín', 'Colegio Central', '4', 'Centro', 'C-001 - Carla Gómez', 2, 'Sí', 'Activo'],
                ['L-002', 'Beto Ruiz', 'Líder', '', $e['l2']->telefono, '', '', '', '', '', 'C-002 - Ciro Vega', 0, 'No', 'Inactivo'],
                ['C-001', 'Carla Gómez', 'Coordinador', '', $e['c1']->telefono, '', '', '', '', '', '', 0, 'No', 'Activo'],
                ['C-002', 'Ciro Vega', 'Coordinador', '', $e['c2']->telefono, '', '', '', '', '', '', 0, 'No', 'Activo'],
            ])
            ->and(detallesDeAuditoria('exportacion'))->toBe(['fichas de líderes (4 filas)']);
    });

    it('el coordinador exporta solo sus líderes, sin él mismo', function () {
        $e = escenarioFichas();

        expect(array_column(array_slice(fichasExportadas($e['c1'])['Líderes'], 3), 0))->toBe(['L-001']);
    });

    it('el líder no exporta (403)', function () {
        $e = escenarioFichas();

        ingresarComo($e['l1'])->get(route('usuarios.exportar'))->assertForbidden();
    });
});
