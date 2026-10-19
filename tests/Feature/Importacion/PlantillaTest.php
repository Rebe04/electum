<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Usuario;

describe('RF-IMP-01 Plantilla', function () {
    it('trae Referidos (solo encabezado), Instrucciones, y los puestos y barrios activos, sin título', function () {
        Puesto::factory()->create(['nombre' => 'Escuela Norte', 'municipio_id' => sanMartin()->id, 'mesas' => 6]);
        Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id, 'mesas' => null]);
        Puesto::factory()->create(['nombre' => 'I.E. Granada', 'municipio_id' => granada()->id, 'mesas' => 10]);
        Puesto::factory()->inactivo()->create(['nombre' => 'Cerrado', 'municipio_id' => sanMartin()->id]);
        Barrio::factory()->create(['nombre' => 'Centro']);
        Barrio::factory()->create(['nombre' => 'Álamos']);
        Barrio::factory()->inactivo()->create(['nombre' => 'Viejo']);
        Barrio::factory()->de(granada())->create(['nombre' => 'El Bosque']);

        $respuesta = ingresarComo(Usuario::factory()->lider()->create())->get(route('importacion.plantilla'))->assertOk();
        $ruta = tempnam(sys_get_temp_dir(), 'plantilla').'.xlsx';
        file_put_contents($ruta, $respuesta->streamedContent());
        $libro = leerLibro($ruta);

        expect($respuesta->headers->get('Content-Disposition'))->toBe('attachment; filename=plantilla-referidos.xlsx')
            ->and(array_keys($libro))->toBe(['Referidos', 'Instrucciones', 'Puestos', 'Barrios'])
            ->and($libro['Referidos'])->toBe([['Nombre completo', 'Cédula', 'Teléfono', 'Departamento', 'Municipio', 'Puesto de votación', 'Mesa', 'Barrio o vereda']])
            ->and($libro['Instrucciones'][0])->toBe(['#', 'Instrucción'])
            ->and(count($libro['Instrucciones']))->toBe(7)
            ->and($libro['Instrucciones'][3])->toBe([3, 'Departamento: solo hace falta si el municipio no es San Martín (Meta) y su nombre se repite en otro departamento.'])
            ->and($libro['Puestos'])->toBe([
                ['Puesto de votación', 'Municipio', 'Departamento', 'Mesas'],
                ['I.E. Granada', 'Granada', 'Meta', 10],
                ['Colegio Central', 'San Martín', 'Meta'],
                ['Escuela Norte', 'San Martín', 'Meta', 6],
            ])
            ->and($libro['Barrios'])->toBe([
                ['Barrio o vereda', 'Municipio', 'Departamento'],
                ['El Bosque', 'Granada', 'Meta'],
                ['Álamos', 'San Martín', 'Meta'],
                ['Centro', 'San Martín', 'Meta'],
            ]);
    });

    it('la descargan todos los roles excepto el testigo y el encuestador', function (string $rol, int $estado) {
        sanMartin();

        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('importacion.plantilla'))->assertStatus($estado);
    })->with([
        'admin' => ['admin', 200], 'coordinador' => ['coordinador', 200], 'líder' => ['lider', 200],
        'testigo' => ['testigo', 403], 'encuestador' => ['encuestador', 403],
    ]);
});
