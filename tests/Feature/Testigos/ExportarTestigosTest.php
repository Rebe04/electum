<?php

declare(strict_types=1);
use Carbon\CarbonImmutable;

use function Pest\Laravel\travelTo;

describe('RF-TES-09 Exportar testigos', function () {
    it('el libro trae las hojas Testigos (con alcance) y Cobertura de mesas, y se audita', function () {
        $e = escenarioTestigos();
        travelTo(CarbonImmutable::parse('2026-10-17 10:00', 'America/Bogota'));
        config(['app.name' => 'Campaña Prueba']);
        testigoDe($e, $e['c1'], ['nombre_completo' => 'Pedro Pablo', 'cedula' => '801', 'telefono' => '3001112233', 'correo' => 'p@c.co', 'mesas' => [1, 2], 'observaciones' => 'Nota']);
        testigoDe($e, $e['c2'], ['nombre_completo' => 'De Otro']);

        $respuesta = ingresarComo($e['c1'])->get(route('testigos.exportar'))->assertOk();
        $ruta = tempnam(sys_get_temp_dir(), 'testigos').'.xlsx';
        file_put_contents($ruta, $respuesta->streamedContent());
        $libro = leerLibro($ruta);

        expect($respuesta->headers->get('Content-Disposition'))->toBe('attachment; filename=testigos-2026-10-17.xlsx')
            ->and(array_keys($libro))->toBe(['Testigos', 'Cobertura de mesas'])
            ->and($libro['Testigos'][0])->toBe(['Testigos electorales — Campaña Prueba — generado 2026-10-17 10:00 por C-001'])
            ->and(array_slice($libro['Testigos'], 2))->toBe([
                ['Nombre completo', 'Cédula', 'Teléfono', 'Correo', 'Municipio', 'Puesto de votación', 'Mesa(s)', 'Responsabilidad', 'Observaciones', 'Registrado por', 'Estado'],
                ['Pedro Pablo', '801', '3001112233', 'p@c.co', 'San Martín (Meta)', 'Colegio Central', '1, 2', 'Testigo de mesa', 'Nota', 'C-001 - Carla Gómez', 'Activo'],
            ])
            ->and($libro['Cobertura de mesas'][2])->toBe(['Municipio', 'Puesto de votación', 'Mesas del puesto', 'Testigos', 'Mesas cubiertas', 'Mesas sin testigo', 'Cobertura %', 'Mesas sin testigo (números)', 'Mesas con más de un testigo'])
            ->and($libro['Cobertura de mesas'][3])->toBe(['San Martín (Meta)', 'Colegio Central', 6, 2, 2, 4, 33, '3, 4, 5, 6', '—'])
            ->and(detallesDeAuditoria('exportacion'))->toBe(['testigos (1 filas)']);
    });
});
