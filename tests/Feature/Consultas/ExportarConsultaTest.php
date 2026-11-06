<?php

declare(strict_types=1);

use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use Database\Factories\ConsultaFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @param  array<string, string|int>  $filtros
 * @return array{respuesta: StreamedResponse, libro: array<string, list<array<int, mixed>>>}
 */
function descargarConsulta(Consulta $consulta, Usuario $admin, array $filtros = []): array
{
    $respuesta = ingresarComo($admin)->get(route('consultas.exportar', ['consulta' => $consulta, ...$filtros]))->assertOk();
    $ruta = tempnam(sys_get_temp_dir(), 'consulta').'.xlsx';
    file_put_contents($ruta, $respuesta->streamedContent());

    /** @var StreamedResponse $base */
    $base = $respuesta->baseResponse;

    return ['respuesta' => $base, 'libro' => leerLibro($ruta)];
}

describe('RF-CON-10 Exportar a Excel (escenario Q)', function () {
    it('trae Respuestas, Resumen y Avance con la marca en el nombre y en la fila 1 de cada hoja', function () {
        $q = escenarioQ();
        ['respuesta' => $respuesta, 'libro' => $libro] = descargarConsulta($q['consulta'], $q['admin']);
        $marca = fn (string $titulo) => "USO INTERNO — NO PUBLICAR · {$titulo} · Sondeo Q (todos los barrios) · ".config('app.name').' · generado 2026-10-20 15:00 por A-900';

        expect($respuesta->headers->get('Content-Disposition'))->toBe("attachment; filename=USO-INTERNO-NO-PUBLICAR-consulta-{$q['consulta']->id}-2026-10-20.xlsx")
            ->and($respuesta->headers->get('Cache-Control'))->toContain('no-store')
            ->and(array_keys($libro))->toBe(['Respuestas', 'Resumen', 'Avance'])
            ->and($libro['Respuestas'][0])->toBe([$marca('Respuestas (anónimas)')])
            ->and($libro['Resumen'][0])->toBe([$marca('Resumen (sin anuladas)')])
            ->and($libro['Avance'][0])->toBe([$marca('Avance del trabajo de campo')]);
    });

    it('la hoja Respuestas lleva todas, incluidas las anuladas, con su alerta de calidad', function () {
        $q = escenarioQ();
        $hoja = descargarConsulta($q['consulta'], $q['admin'])['libro']['Respuestas'];
        $datos = array_slice($hoja, 3);
        $porHora = fn (string $hora) => array_values(array_filter($datos, fn (array $f) => $f[1] === $hora))[0];

        expect($hoja[2])->toBe(['N.º', 'Fecha y hora', 'Barrio / vereda', 'Encuestador', '1. Intención', '2. Segunda', '3. Decisión', '4. Problema', '5. Edad', 'Anulada', 'Motivo de anulación', 'Alerta de calidad'])
            ->and($datos)->toHaveCount(52)
            ->and(array_slice($porHora('2026-10-15 08:00'), 1))->toBe(['2026-10-15 08:00', 'Centro', 'E-001 · Elena Ruiz', 'Beto', 'Ana', 'Totalmente decidido', 'Empleo', '18–29', 'No'])
            ->and(array_slice($porHora('2026-10-20 09:00'), 9))->toBe(['No', '', '6 o más consultas en 10 minutos'])
            ->and(array_slice($porHora('2026-10-20 10:00'), 9))->toBe(['No', '', '4 respuestas idénticas seguidas'])
            ->and(array_slice($porHora('2026-10-20 12:00'), 9))->toBe(['Sí', 'Inventadas']);
    });

    it('la hoja Resumen trae las válidas, el margen, cada pregunta y quién va adelante por barrio', function () {
        $q = escenarioQ();
        $hoja = array_slice(descargarConsulta($q['consulta'], $q['admin'])['libro']['Resumen'], 2);

        expect($hoja[0])->toBe(['Pregunta', 'Opción', 'Cantidad', 'Porcentaje', 'Quién va adelante'])
            ->and($hoja[1])->toBe(['Consultas válidas', '', 42])
            ->and($hoja[2])->toBe(['Margen de error (95 % de confianza)', '± 15,1 puntos'])
            ->and($hoja[3])->toBe([])
            ->and(array_slice($hoja, 4, 4))->toEqual([
                ['1. Intención', 'Ana', 20, 47.6],
                ['1. Intención', 'Beto', 16, 38.1],
                ['1. Intención', 'Carla', 6, 14.3],
                [],
            ])
            ->and(in_array(['5. Edad', '18–29', 14, 33.3], $hoja))->toBeTrue()
            ->and(array_slice($hoja, -3))->toEqual([
                ['Por barrio', 'Centro', 32, 43.8, 'Beto (ventaja 6,3 pts, margen ± 17,3)'],
                ['Por barrio', 'Norte', 6, 66.7, 'Pocas consultas (mínimo 30)'],
                ['Por barrio', 'Sur', 4, 100, 'Pocas consultas (mínimo 30)'],
            ]);
    });

    it('la hoja Avance, sin filtros, va por encuestador y luego por barrio', function () {
        $q = escenarioQ();
        $hoja = array_slice(descargarConsulta($q['consulta'], $q['admin'], ['barrio' => $q['sur']->id])['libro']['Avance'], 2);

        expect($hoja)->toEqual([
            ['Tipo', 'Nombre', 'Barrios asignados', 'Meta', 'Hechas', 'Avance %', 'Alertas'],
            ['Encuestador', 'E-001 · Elena Ruiz', 'Centro, Norte', 60, 36, 60, '6 o más consultas en 10 minutos'],
            ['Encuestador', 'E-002 · Mario Díaz', 'Centro, Sur', 40, 6, 15, 'respuestas idénticas seguidas (4 o más)'],
            [],
            ['Barrio', 'Centro', '', 50, 32, 64],
            ['Barrio', 'Norte', '', 20, 6, 30],
            ['Barrio', 'Sur', '', 30, 4, 13.3],
        ]);
    });

    it('con filtros: el título los dice, Respuestas filtra (con anuladas) y la descarga se audita con filtros y filas', function () {
        $q = escenarioQ();
        ['libro' => $libro] = descargarConsulta($q['consulta'], $q['admin'], ['barrio' => $q['sur']->id, 'desde' => '2026-10-20']);

        expect($libro['Respuestas'][0][0])->toContain('· Sondeo Q (barrio: Sur, desde 2026-10-20) ·')
            ->and(array_slice($libro['Respuestas'], 3))->toHaveCount(14)
            ->and($libro['Resumen'][3])->toBe(['Consultas válidas', '', 4])
            ->and(detallesDeAuditoria('consulta_exportada'))->toBe(['Sondeo Q (barrio: Sur, desde 2026-10-20): 14 filas']);
    });

    it('sin pregunta principal, el Resumen no trae Por barrio', function () {
        $consulta = Consulta::factory()->create();
        ConsultaFactory::preguntasDe($consulta, ['A' => ['Sí', 'No']], 'ninguna');
        ConsultaRespuesta::factory()->create(['consulta_id' => $consulta->id]);

        $hoja = descargarConsulta($consulta, adminConsultas())['libro']['Resumen'];

        expect(array_filter($hoja, fn (array $f) => ($f[0] ?? null) === 'Por barrio'))->toBe([]);
    });

    it('un filtro inválido no descarga', function () {
        $q = escenarioQ();

        ingresarComo($q['admin'])->from(route('consultas.show', $q['consulta']))
            ->get(route('consultas.exportar', ['consulta' => $q['consulta'], 'desde' => 'ayer']))
            ->assertSessionHasErrors('desde');

        expect(detallesDeAuditoria('consulta_exportada'))->toBe([]);
    });

    it('solo el administrador descarga (403)', function (string $rol) {
        $consulta = Consulta::factory()->create();

        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('consultas.exportar', $consulta))->assertForbidden();
    })->with(['coordinador', 'lider', 'encuestador']);
});
