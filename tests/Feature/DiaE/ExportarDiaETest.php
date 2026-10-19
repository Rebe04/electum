<?php

declare(strict_types=1);

use App\Models\ReporteMesa;
use App\Models\Testigo;
use App\Models\Usuario;
use Carbon\CarbonImmutable;

use function Pest\Laravel\travelTo;

/**
 * Libro descargado del Día E, por hoja.
 *
 * @return array<string, list<array<int, mixed>>>
 */
function libroDiaE(Usuario $quien): array
{
    $respuesta = ingresarComo($quien)->get(route('diae.exportar'))->assertOk();
    $ruta = tempnam(sys_get_temp_dir(), 'dia-e').'.xlsx';
    file_put_contents($ruta, $respuesta->streamedContent());

    return leerLibro($ruta);
}

describe('RF-DIA-09 Exportar Día E', function () {
    it('el administrador descarga Consolidado, Mesas y Avance por puesto, y se audita', function () {
        $e = escenarioDiaE();
        $e['R4']->update(['sufragantes' => 70, 'observaciones' => 'Reclamación']);
        travelTo(CarbonImmutable::parse('2026-10-25 18:30', 'America/Bogota'));

        $respuesta = ingresarComo($e['admin'])->get(route('diae.exportar'))->assertOk();
        $ruta = tempnam(sys_get_temp_dir(), 'dia-e').'.xlsx';
        file_put_contents($ruta, $respuesta->streamedContent());
        $libro = leerLibro($ruta);

        expect($respuesta->headers->get('Content-Disposition'))->toBe('attachment; filename=dia-e-2026-10-25.xlsx')
            ->and(array_keys($libro))->toBe(['Consolidado', 'Mesas', 'Avance por puesto'])
            // Las celdas vacías se leen como '' (y las del final no aparecen).
            ->and($libro['Consolidado'][0])->toBe(['Consolidado E-14 — 3 de 4 mesas — 2026-10-25 18:30'])
            ->and(array_slice($libro['Consolidado'], 2))->toBe([
                ['Candidato o lista', 'Votos', '% de votos válidos'],
                ['Lista A', 122, 58.9],
                ['Lista B', 75, 36.2],
                ['Votos en blanco', 10],
                ['Votos nulos', 4],
                ['No marcados', 4],
                ['Total votos en la urna', 215],
            ])
            ->and($libro['Mesas'][0])->toBe(['Reportes por mesa — 2026-10-25 18:30'])
            ->and(array_slice($libro['Mesas'], 2))->toBe([
                ['Municipio', 'Puesto', 'Mesa', 'Testigo', 'Teléfono', 'Hora', 'Sufragantes E-11', 'Votos en la urna', 'Lista A', 'Lista B', 'Blanco', 'Nulos', 'No marcados', 'Cuenta en consolidado', 'Alertas', 'Observaciones'],
                ['San Martín (Meta)', 'Colegio Central', 3, 'Testigo Tres', '3000000003', '2026-10-25 10:00', 70, 60, 30, 25, 2, 2, 1, 'Sí', '', 'Reclamación'],
                ['San Martín (Meta)', 'Colegio Central', 1, 'Testigo Dos', '3000000002', '2026-10-25 09:00', '', 90, 52, 30, 5, 1, 2, 'Sí', 'Otro testigo reportó cifras distintas para esta misma mesa.'],
                ['San Martín (Meta)', 'Colegio Central', 2, 'Testigo Uno', '3000000001', '2026-10-25 08:30', '', 65, 40, 20, 3, 1, 1, 'Sí'],
                ['San Martín (Meta)', 'Colegio Central', 1, 'Testigo Uno', '3000000001', '2026-10-25 08:00', '', 90, 50, 30, 5, 3, 2, 'No (hay un reporte más reciente)', 'Otro testigo reportó cifras distintas para esta misma mesa.'],
            ])
            ->and($libro['Avance por puesto'][0])->toBe(['Avance por puesto — 2026-10-25 18:30'])
            ->and(array_slice($libro['Avance por puesto'], 2))->toBe([
                ['Municipio', 'Puesto', 'Mesas', 'Reportadas', 'Mesas pendientes'],
                ['San Martín (Meta)', 'Colegio Central', 4, 3, '4'],
                ['San Martín (Meta)', 'Escuela Norte', '', 0, 'Defina las mesas del puesto'],
            ])
            ->and(detallesDeAuditoria('exportacion'))->toBe(['día E (4 reportes)']);
    });

    it('el coordinador exporta solo lo que ve; sin pendientes, "—"', function () {
        $e = escenarioDiaE();
        $e['central']->update(['mesas' => 2]);

        $libro = libroDiaE($e['c1']);

        expect($libro['Consolidado'][0][0])->toStartWith('Consolidado E-14 — 2 de 2 mesas — ')
            ->and(array_column(array_slice($libro['Mesas'], 3), 3))->toBe(['Testigo Dos', 'Testigo Uno', 'Testigo Uno'])
            ->and($libro['Avance por puesto'][3])->toBe(['San Martín (Meta)', 'Colegio Central', 2, 2, '—'])
            ->and(detallesDeAuditoria('exportacion'))->toBe(['día E (3 reportes)']);
    });

    it('sin mesas definidas el título dice "?" mesas', function () {
        $admin = Usuario::factory()->admin()->create();

        expect(libroDiaE($admin)['Consolidado'][0][0])->toStartWith('Consolidado E-14 — 0 de ? mesas — ');
    });

    it('la hoja Mesas trae todos los reportes, sin el límite de 400 del tablero', function () {
        $admin = Usuario::factory()->admin()->create();
        $testigo = Testigo::factory()->create();
        ReporteMesa::query()->insert(array_map(fn (int $mesa) => [
            'testigo_id' => $testigo->id, 'puesto_id' => $testigo->puesto_id, 'mesa' => $mesa, 'votos_urna' => 0,
            'foto' => "e14/{$mesa}.jpg", 'enviado_por' => $admin->id,
        ], range(1, 401)));

        expect(libroDiaE($admin)['Mesas'])->toHaveCount(3 + 401);
    });

    it('un líder no exporta (403)', function () {
        ingresarComo(Usuario::factory()->lider()->create())->get(route('diae.exportar'))->assertForbidden();
    });
});
