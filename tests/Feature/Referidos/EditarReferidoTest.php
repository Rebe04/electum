<?php

declare(strict_types=1);

use App\Enums\EstadoReferido;
use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\assertDatabaseHas;

/**
 * Datos del formulario de edición con los valores actuales del registro.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosEdicion(Referido $referido, array $cambios = []): array
{
    return [
        'nombre_completo' => $referido->nombre_completo,
        'cedula' => $referido->cedula,
        'telefono' => $referido->telefono,
        'municipio_id' => $referido->municipio_id,
        'puesto_id' => $referido->puesto_id,
        'puesto_texto' => $referido->puesto_texto,
        'mesa' => $referido->mesa,
        'barrio_id' => $referido->barrio_id,
        ...$cambios,
    ];
}

/**
 * @param  array<string, mixed>  $cambios
 * @return TestResponse<Response>
 */
function editarReferido(Usuario $como, Referido $referido, array $cambios = []): TestResponse
{
    return ingresarComo($como)
        ->from(route('referidos.index'))
        ->put(route('referidos.update', $referido), datosEdicion($referido, $cambios));
}

describe('RF-REF-06 Editar', function () {
    it('un coordinador corrige la mesa de un registro de su líder y el líder ve la corrección', function () {
        $coord = Usuario::factory()->coordinador()->create();
        $lider = Usuario::factory()->lider($coord)->create();
        $referido = Referido::factory()->de($lider)->sinMesa()->create();

        $respuesta = editarReferido($coord, $referido, ['mesa' => ' 4 ']);

        $respuesta->assertRedirect(route('referidos.index'))->assertSessionHasNoErrors();
        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Cambios guardados']);
        $referido->refresh();
        expect($referido->mesa)->toBe('4')
            ->and($referido->actualizado_por)->toBe($coord->id)
            ->and($referido->actualizado_en)->not->toBeNull()
            ->and($referido->lider_id)->toBe($lider->id)
            ->and($referido->registrado_por)->toBe($lider->id);

        ingresarComo($lider)->get(route('referidos.index'))
            ->assertInertia(fn (Assert $p) => $p->where('filas.data.0.id', $referido->id)->where('filas.data.0.mesa', '4'));
    });

    it('un coordinador no edita lo de otro coordinador (404)', function () {
        $otro = Usuario::factory()->coordinador()->create();
        $referido = Referido::factory()->de(Usuario::factory()->lider($otro)->create())->sinMesa()->create();

        editarReferido(Usuario::factory()->coordinador()->create(), $referido, ['mesa' => '4'])->assertNotFound();

        expect($referido->refresh()->mesa)->toBeNull();
    });

    it('un líder no edita un registro ajeno (404) y sí el suyo', function () {
        $lider = Usuario::factory()->lider()->create();
        $ajeno = Referido::factory()->create();
        $suyo = Referido::factory()->de($lider)->create(['nombre_completo' => 'Ana Pérez']);

        editarReferido($lider, $ajeno, ['mesa' => '9'])->assertNotFound();
        editarReferido($lider, $suyo, ['nombre_completo' => 'Ana María Pérez'])->assertSessionHasNoErrors();

        expect($suyo->refresh()->nombre_completo)->toBe('Ana María Pérez');
    });

    it('el líder no reasigna: el lider_id que envíe se ignora', function () {
        $lider = Usuario::factory()->lider()->create();
        $otro = Usuario::factory()->lider()->create();
        $referido = Referido::factory()->de($lider)->create();

        editarReferido($lider, $referido, ['lider_id' => $otro->id])->assertSessionHasNoErrors();

        expect($referido->refresh()->lider_id)->toBe($lider->id);
    });

    it('el testigo y el encuestador no editan (403)', function (string $rol) {
        editarReferido(Usuario::factory()->{$rol}()->create(), Referido::factory()->create())->assertForbidden();
    })->with(['testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('un registro inexistente responde 404', function () {
        $admin = Usuario::factory()->admin()->create();

        ingresarComo($admin)->put('/referidos/999999', [])->assertNotFound();
        ingresarComo($admin)->put('/referidos/abc', [])->assertNotFound();
    });

    it('un registro descartado no se edita: debe restaurarse antes', function () {
        $referido = Referido::factory()->descartado()->sinMesa()->create();

        editarReferido(Usuario::factory()->admin()->create(), $referido, ['mesa' => '4'])
            ->assertSessionHasErrors(['estado' => 'Este registro está descartado: restáurelo antes de editarlo.']);

        expect($referido->refresh()->mesa)->toBeNull()
            ->and(detallesDeAuditoria('edicion'))->toBe([]);
    });

    it('valida y normaliza como al registrar y no pide la autorización de datos', function () {
        config(['campana.autorizacion_datos' => true]);
        $admin = Usuario::factory()->admin()->create();
        $referido = Referido::factory()->create();

        editarReferido($admin, $referido, ['nombre_completo' => 'Ana', 'telefono' => '12'])
            ->assertSessionHasErrors(['nombre_completo', 'telefono']);
        editarReferido($admin, $referido, ['cedula' => '01.234.567', 'telefono' => '+57 300 123 4567', 'nombre_completo' => ' Ana   Pérez '])
            ->assertSessionHasNoErrors();

        $referido->refresh();
        expect($referido->cedula)->toBe('1234567')
            ->and($referido->telefono)->toBe('3001234567')
            ->and($referido->nombre_completo)->toBe('Ana Pérez');
    });

    it('conserva el puesto y el barrio actuales aunque estén inactivos, pero no acepta otros inactivos', function () {
        $admin = Usuario::factory()->admin()->create();
        $puesto = Puesto::factory()->create(['municipio_id' => sanMartin()->id]);
        $barrio = Barrio::factory()->create();
        $referido = Referido::factory()->create(['municipio_id' => sanMartin()->id, 'puesto_id' => $puesto->id, 'barrio_id' => $barrio->id]);
        $puesto->update(['activo' => false]);
        $barrio->update(['activo' => false]);
        Puesto::factory()->create(['municipio_id' => sanMartin()->id]);
        $otroPuesto = Puesto::factory()->inactivo()->create(['municipio_id' => sanMartin()->id]);
        $otroBarrio = Barrio::factory()->inactivo()->create();

        editarReferido($admin, $referido, ['mesa' => '7'])->assertSessionHasNoErrors();
        editarReferido($admin, $referido, ['puesto_id' => $otroPuesto->id, 'barrio_id' => $otroBarrio->id])
            ->assertSessionHasErrors(['puesto_id', 'barrio_id']);
    });

    it('con un puesto de la lista se descarta el texto escrito', function () {
        $puesto = Puesto::factory()->create(['municipio_id' => sanMartin()->id]);
        $referido = Referido::factory()->conPuestoEscrito()->create(['municipio_id' => sanMartin()->id]);

        editarReferido(Usuario::factory()->admin()->create(), $referido, ['puesto_id' => $puesto->id])->assertSessionHasNoErrors();

        $referido->refresh();
        expect($referido->puesto_id)->toBe($puesto->id)->and($referido->puesto_texto)->toBeNull();
    });
});

describe('RF-REF-06 Reasignar líder', function () {
    it('el admin reasigna a otro líder y el coordinador entre sus líderes o a sí mismo', function () {
        $admin = Usuario::factory()->admin()->create();
        $coord = Usuario::factory()->coordinador()->create();
        [$l1, $l2] = Usuario::factory()->lider($coord)->count(2)->create()->all();
        $referido = Referido::factory()->de($l1)->create();

        editarReferido($admin, $referido, ['lider_id' => $l2->id])->assertSessionHasNoErrors();
        expect($referido->refresh()->lider_id)->toBe($l2->id);

        editarReferido($coord, $referido, ['lider_id' => $coord->id])->assertSessionHasNoErrors();
        expect($referido->refresh()->lider_id)->toBe($coord->id)
            ->and($referido->registrado_por)->toBe($l1->id);
    });

    it('el coordinador no reasigna fuera de su alcance', function () {
        $coord = Usuario::factory()->coordinador()->create();
        $referido = Referido::factory()->de(Usuario::factory()->lider($coord)->create())->create();
        $ajeno = Usuario::factory()->lider(Usuario::factory()->coordinador()->create())->create();

        editarReferido($coord, $referido, ['lider_id' => $ajeno->id])
            ->assertSessionHasErrors(['lider_id' => 'Elija un líder responsable de la lista.']);
        editarReferido($coord, $referido, ['lider_id' => Usuario::factory()->admin()->create()->id])->assertSessionHasErrors('lider_id');
    });

    it('no reasigna a un usuario inactivo, pero conserva el líder actual aunque esté inactivo', function () {
        $admin = Usuario::factory()->admin()->create();
        $lider = Usuario::factory()->lider()->create();
        $referido = Referido::factory()->de($lider)->create();
        $lider->update(['activo' => false]);

        editarReferido($admin, $referido, ['lider_id' => Usuario::factory()->lider()->inactivo()->create()->id])
            ->assertSessionHasErrors('lider_id');
        editarReferido($admin, $referido, ['lider_id' => $lider->id, 'mesa' => '8'])->assertSessionHasNoErrors();

        expect($referido->refresh()->mesa)->toBe('8');
    });

    it('nunca reasigna a un testigo, un encuestador ni al usuario de soporte', function (string $rol) {
        $referido = Referido::factory()->create();

        editarReferido(Usuario::factory()->admin()->create(), $referido, ['lider_id' => Usuario::factory()->{$rol}()->create()->id])
            ->assertSessionHasErrors('lider_id');
    })->with(['testigo' => ['testigo'], 'encuestador' => ['encuestador'], 'soporte' => ['soporte']]);

    it('lider_id debe ser un número', function () {
        editarReferido(Usuario::factory()->admin()->create(), Referido::factory()->create(), ['lider_id' => 'L-001'])
            ->assertSessionHasErrors('lider_id');
    });
});

describe('RF-REF-06 Duplicados al editar', function () {
    it('cambiar a una cédula que el mismo líder ya tiene se rechaza en la cédula', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create(['cedula' => '2222222']);
        $referido = Referido::factory()->de($lider)->create(['cedula' => '1111111']);

        editarReferido($lider, $referido, ['cedula' => '2222222'])
            ->assertSessionHasErrors(['cedula' => 'Usted ya tiene registrada a esta persona (misma cédula).']);

        expect($referido->refresh()->cedula)->toBe('1111111');
    });

    it('reasignar a un líder que ya tiene a esa persona se rechaza en la cédula', function () {
        $destino = Usuario::factory()->lider()->create();
        Referido::factory()->de($destino)->create(['cedula' => '1111111']);
        $referido = Referido::factory()->create(['cedula' => '1111111']);

        editarReferido(Usuario::factory()->admin()->create(), $referido, ['lider_id' => $destino->id])
            ->assertSessionHasErrors(['cedula' => 'El líder responsable ya tiene registrada a esta persona (misma cédula).']);
    });

    it('cambiar a una cédula de otro líder pide confirmación y luego guarda', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->create(['cedula' => '3333333']);
        $referido = Referido::factory()->de($lider)->create(['cedula' => '1111111']);

        editarReferido($lider, $referido, ['cedula' => '3333333'])
            ->assertSessionHasErrors(['confirmar_duplicado' => __('referidos.confirmar_duplicado')]);
        expect($referido->refresh()->cedula)->toBe('1111111');

        editarReferido($lider, $referido, ['cedula' => '3333333', 'confirmar_duplicado' => true])->assertSessionHasNoErrors();
        expect($referido->refresh()->cedula)->toBe('3333333');
    });

    it('si no cambian la cédula ni el líder no se pide confirmación', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->create(['cedula' => '3333333']);
        $referido = Referido::factory()->de($lider)->create(['cedula' => '3333333']);

        editarReferido($lider, $referido, ['mesa' => '2'])->assertSessionHasNoErrors();
    });

    it('si otro registro igual se activa al mismo tiempo, responde con el error de la cédula', function () {
        $lider = Usuario::factory()->lider()->create();
        $referido = Referido::factory()->de($lider)->create(['cedula' => '1111111']);
        $otro = Referido::factory()->de($lider)->descartado()->create(['cedula' => '2222222']);
        Referido::updating(function () use ($otro): void {
            // Simula otro envío simultáneo: el mismo líder activa esa cédula justo antes.
            DB::table('referidos')->where('id', $otro->id)->update(['estado' => EstadoReferido::Activo->value]);
        });

        editarReferido($lider, $referido, ['cedula' => '2222222'])
            ->assertSessionHasErrors(['cedula' => 'Usted ya tiene registrada a esta persona (misma cédula).']);
        Referido::flushEventListeners();

        expect($referido->refresh()->cedula)->toBe('1111111')
            ->and(detallesDeAuditoria('edicion'))->toBe([]);
    });
});

describe('RF-REF-06 Editar frente a un descarte simultáneo', function () {
    it('si lo descartan mientras se edita, la edición se rechaza', function () {
        $lider = Usuario::factory()->lider()->create();
        $referido = Referido::factory()->de($lider)->create(['mesa' => '1']);
        $descartado = false;

        Referido::retrieved(function (Referido $cargado) use (&$descartado): void {
            // Simula un descarte que se confirma justo después de cargar el registro.
            if (! $descartado) {
                $descartado = true;
                DB::table('referidos')->where('id', $cargado->id)->update(['estado' => EstadoReferido::Descartado->value]);
            }
        });

        editarReferido($lider, $referido, ['mesa' => '4'])
            ->assertSessionHasErrors(['estado' => 'Este registro está descartado: restáurelo antes de editarlo.']);
        Referido::flushEventListeners();

        expect($referido->refresh()->mesa)->toBe('1');
    });
});

describe('RF-REF-06 Auditoría de la edición', function () {
    it('escribe el ejemplo de la spec: mesa vacía a 4 y cambio de líder', function () {
        $l1 = Usuario::factory()->lider()->create(['codigo' => 'L-001']);
        $l2 = Usuario::factory()->lider()->create(['codigo' => 'L-002']);
        $referido = Referido::factory()->de($l1)->sinMesa()->create();

        editarReferido(Usuario::factory()->admin()->create(), $referido, ['mesa' => '4', 'lider_id' => $l2->id])->assertSessionHasNoErrors();

        expect(detallesDeAuditoria('edicion'))->toBe(["referido #{$referido->id}: mesa: — → 4; líder: L-001 → L-002"]);
    });

    it('escribe todos los cambios en el orden de la spec', function () {
        $nuevoPuesto = Puesto::factory()->create(['municipio_id' => granada()->id, 'nombre' => 'Colegio Nuevo']);
        $nuevoBarrio = Barrio::factory()->de(granada())->create(['nombre' => 'La Esperanza']);
        $referido = Referido::factory()->de(Usuario::factory()->lider()->create(['codigo' => 'L-010']))->conPuestoEscrito('Escuela rural')->create([
            'nombre_completo' => 'Ana Pérez',
            'cedula' => '1111111',
            'telefono' => '3001111111',
            'municipio_id' => sanMartin()->id,
            'mesa' => '3',
            'barrio_id' => Barrio::factory()->create(['nombre' => 'Centro'])->id,
        ]);
        $destino = Usuario::factory()->lider()->create(['codigo' => 'L-020']);

        editarReferido(Usuario::factory()->admin()->create(), $referido, [
            'nombre_completo' => 'Ana María Pérez',
            'cedula' => '2222222',
            'telefono' => '3002222222',
            'municipio_id' => granada()->id,
            'puesto_id' => $nuevoPuesto->id,
            'mesa' => '',
            'barrio_id' => $nuevoBarrio->id,
            'lider_id' => $destino->id,
        ])->assertSessionHasNoErrors();

        expect(detallesDeAuditoria('edicion'))->toBe(["referido #{$referido->id}: "
            .'nombre: Ana Pérez → Ana María Pérez; cédula: 1111111 → 2222222; teléfono: 3001111111 → 3002222222; '
            .'municipio: San Martín (Meta) → Granada (Meta); puesto: Escuela rural → Colegio Nuevo; mesa: 3 → —; '
            .'barrio: Centro → La Esperanza; líder: L-010 → L-020']);
    });

    it('un barrio escrito a mano se audita con su texto', function () {
        $referido = Referido::factory()->create([
            'municipio_id' => sanMartin()->id,
            'barrio_id' => Barrio::factory()->create(['nombre' => 'Centro'])->id,
        ]);

        editarReferido(Usuario::factory()->admin()->create(), $referido, [
            'municipio_id' => granada()->id,
            'puesto_id' => null,
            'puesto_texto' => 'Escuela rural',
            'barrio_id' => null,
            'barrio_texto' => 'Vereda La Cumbre',
        ])->assertSessionHasNoErrors();

        expect($referido->refresh()->only(['barrio_id', 'barrio_texto']))->toBe(['barrio_id' => null, 'barrio_texto' => 'Vereda La Cumbre'])
            ->and(detallesDeAuditoria('edicion')[0])->toContain('barrio: Centro → Vereda La Cumbre');
    });

    it('conserva el barrio actual aunque sea de otro municipio (barrios de antes de que fueran por municipio)', function () {
        $referido = Referido::factory()->create([
            'municipio_id' => granada()->id,
            'barrio_id' => Barrio::factory()->create(['nombre' => 'Centro'])->id,
        ]);

        editarReferido(Usuario::factory()->admin()->create(), $referido, ['mesa' => '7'])->assertSessionHasNoErrors();

        expect($referido->refresh()->mesa)->toBe('7');
    });

    it('sin cambios escribe "sin cambios"', function () {
        $referido = Referido::factory()->create();

        editarReferido(Usuario::factory()->admin()->create(), $referido)->assertSessionHasNoErrors();

        expect(detallesDeAuditoria('edicion'))->toBe(["referido #{$referido->id}: sin cambios"]);
    });

    it('la edición queda a nombre de quien edita', function () {
        $coord = Usuario::factory()->coordinador()->create();
        $referido = Referido::factory()->de(Usuario::factory()->lider($coord)->create())->create();

        editarReferido($coord, $referido, ['mesa' => '5'])->assertSessionHasNoErrors();

        assertDatabaseHas('auditoria', ['accion' => 'edicion', 'usuario_id' => $coord->id]);
    });
});

describe('RF-REF-06 Soporte', function () {
    it('edita un registro descartado sin restaurarlo', function () {
        $referido = Referido::factory()->descartado()->sinMesa()->create();

        editarReferido(Usuario::factory()->soporte()->create(), $referido, ['mesa' => '6'])->assertSessionHasNoErrors();

        $referido->refresh();
        expect($referido->mesa)->toBe('6')->and($referido->estado)->toBe(EstadoReferido::Descartado);
    });

    it('reasigna a un usuario inactivo', function () {
        $inactivo = Usuario::factory()->lider()->inactivo()->create();
        $referido = Referido::factory()->create();

        editarReferido(Usuario::factory()->soporte()->create(), $referido, ['lider_id' => $inactivo->id])->assertSessionHasNoErrors();

        expect($referido->refresh()->lider_id)->toBe($inactivo->id);
    });

    it('no reasigna a un testigo, un encuestador ni a sí mismo, ni se salta el duplicado del mismo líder', function () {
        $soporte = Usuario::factory()->soporte()->create();
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create(['cedula' => '2222222']);
        $referido = Referido::factory()->de($lider)->create(['cedula' => '1111111']);

        foreach ([Usuario::factory()->testigo()->create(), Usuario::factory()->encuestador()->create(), $soporte] as $destino) {
            editarReferido($soporte, $referido, ['lider_id' => $destino->id])->assertSessionHasErrors('lider_id');
        }
        editarReferido($soporte, $referido, ['cedula' => '2222222'])->assertSessionHasErrors('cedula');
    });
});
