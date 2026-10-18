<?php

declare(strict_types=1);

use App\Enums\EstadoReferido;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\assertDatabaseHas;

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function descartarReferido(Usuario $como, Referido $referido, array $datos = []): TestResponse
{
    return ingresarComo($como)->from(route('referidos.index'))->post(route('referidos.descartar', $referido), $datos);
}

/** @return TestResponse<Response> */
function restaurarReferido(Usuario $como, Referido $referido): TestResponse
{
    return ingresarComo($como)->from(route('referidos.index'))->post(route('referidos.restaurar', $referido));
}

/** @return TestResponse<Response> */
function eliminarReferido(Usuario $como, Referido $referido): TestResponse
{
    return ingresarComo($como)->from(route('referidos.index'))->delete(route('referidos.destroy', $referido));
}

describe('RF-REF-07 Descartar', function () {
    it('un coordinador descarta un registro de su líder con motivo', function () {
        $coord = Usuario::factory()->coordinador()->create();
        $referido = Referido::factory()->de(Usuario::factory()->lider($coord)->create())->create(['cedula' => '1234567']);

        $respuesta = descartarReferido($coord, $referido, ['motivo' => '  Número   equivocado ']);

        $respuesta->assertRedirect(route('referidos.index'))->assertSessionHasNoErrors();
        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Registro descartado']);
        $referido->refresh();
        expect($referido->estado)->toBe(EstadoReferido::Descartado)
            ->and($referido->motivo_descarte)->toBe('Número equivocado')
            // Como el sistema base: quién y cuándo quedan también en la fila.
            ->and($referido->actualizado_por)->toBe($coord->id)
            ->and($referido->actualizado_en)->not->toBeNull()
            ->and(detallesDeAuditoria('descarte'))->toBe(["referido #{$referido->id}, cédula 1234567: Número equivocado"])
            ->and(detallesDeAuditoria('edicion'))->toBe([]);
        assertDatabaseHas('auditoria', ['accion' => 'descarte', 'usuario_id' => $coord->id]);
    });

    it('sin motivo usa "Descartado manualmente"', function (?string $motivo) {
        $referido = Referido::factory()->create();

        descartarReferido(Usuario::factory()->admin()->create(), $referido, $motivo === null ? [] : ['motivo' => $motivo])
            ->assertSessionHasNoErrors();

        expect($referido->refresh()->motivo_descarte)->toBe('Descartado manualmente');
    })->with(['sin enviar' => [null], 'vacío' => [''], 'solo espacios' => ['   ']]);

    it('el motivo tiene máximo 200 caracteres', function () {
        $admin = Usuario::factory()->admin()->create();
        $referido = Referido::factory()->create();

        descartarReferido($admin, $referido, ['motivo' => str_repeat('a', 201)])->assertSessionHasErrors('motivo');
        descartarReferido($admin, $referido, ['motivo' => str_repeat('a', 200)])->assertSessionHasNoErrors();
    });

    it('un registro ya descartado no se descarta de nuevo', function () {
        $referido = Referido::factory()->descartado('Primero')->create();

        descartarReferido(Usuario::factory()->admin()->create(), $referido, ['motivo' => 'Segundo'])
            ->assertSessionHasErrors(['estado' => 'Este registro ya está descartado.']);

        expect($referido->refresh()->motivo_descarte)->toBe('Primero')
            ->and(detallesDeAuditoria('descarte'))->toBe([]);
    });

    it('el líder, el testigo y el encuestador no descartan (403)', function (string $rol) {
        $usuario = Usuario::factory()->{$rol}()->create();
        $referido = Referido::factory()->de($rol === 'lider' ? $usuario : Usuario::factory()->lider()->create())->create();

        descartarReferido($usuario, $referido)->assertForbidden();
    })->with(['líder' => ['lider'], 'testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('un coordinador no descarta lo de otro coordinador (404)', function () {
        $referido = Referido::factory()->de(Usuario::factory()->lider(Usuario::factory()->coordinador()->create())->create())->create();

        descartarReferido(Usuario::factory()->coordinador()->create(), $referido)->assertNotFound();

        expect($referido->refresh()->estado)->toBe(EstadoReferido::Activo);
    });

    it('el soporte no se salta la regla', function () {
        descartarReferido(Usuario::factory()->soporte()->create(), Referido::factory()->descartado()->create())
            ->assertSessionHasErrors('estado');
    });
});

describe('RF-REF-08 Restaurar', function () {
    it('un coordinador restaura un registro de su líder y se borra el motivo', function () {
        $coord = Usuario::factory()->coordinador()->create();
        $referido = Referido::factory()->de(Usuario::factory()->lider($coord)->create())->descartado()->create(['cedula' => '1234567']);

        $respuesta = restaurarReferido($coord, $referido);

        $respuesta->assertRedirect(route('referidos.index'))->assertSessionHasNoErrors();
        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Registro restaurado']);
        $referido->refresh();
        expect($referido->estado)->toBe(EstadoReferido::Activo)
            ->and($referido->motivo_descarte)->toBeNull()
            ->and(detallesDeAuditoria('restauracion'))->toBe(["referido #{$referido->id}, cédula 1234567"])
            ->and(detallesDeAuditoria('edicion'))->toBe([]);
    });

    it('un registro ya activo no se restaura', function () {
        restaurarReferido(Usuario::factory()->admin()->create(), Referido::factory()->create())
            ->assertSessionHasErrors(['estado' => 'Este registro ya está activo.']);

        expect(detallesDeAuditoria('restauracion'))->toBe([]);
    });

    it('no se restaura si el mismo líder ya tiene otro registro activo con esa cédula', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create(['cedula' => '1234567']);
        $referido = Referido::factory()->de($lider)->descartado()->create(['cedula' => '1234567']);

        restaurarReferido(Usuario::factory()->admin()->create(), $referido)
            ->assertSessionHasErrors(['cedula' => 'El líder ya tiene otro registro activo de esta persona: no se puede restaurar.']);

        expect($referido->refresh()->estado)->toBe(EstadoReferido::Descartado);
    });

    it('sí se restaura si la cédula la tiene otro líder (queda como duplicado)', function () {
        Referido::factory()->create(['cedula' => '1234567']);
        $referido = Referido::factory()->descartado()->create(['cedula' => '1234567']);

        restaurarReferido(Usuario::factory()->admin()->create(), $referido)->assertSessionHasNoErrors();

        expect(Referido::query()->duplicados()->whereKey($referido->id)->exists())->toBeTrue();
    });

    it('si otro registro igual se activa al mismo tiempo, responde con el error de la cédula', function () {
        $lider = Usuario::factory()->lider()->create();
        $otro = Referido::factory()->de($lider)->descartado()->create(['cedula' => '1234567']);
        $referido = Referido::factory()->de($lider)->descartado()->create(['cedula' => '1234567']);
        Referido::updating(function () use ($otro): void {
            // Simula otra restauración simultánea del mismo líder y la misma cédula.
            DB::table('referidos')->where('id', $otro->id)->update(['estado' => EstadoReferido::Activo->value]);
        });

        restaurarReferido(Usuario::factory()->admin()->create(), $referido)->assertSessionHasErrors('cedula');
        Referido::flushEventListeners();

        expect($referido->refresh()->estado)->toBe(EstadoReferido::Descartado)
            ->and(detallesDeAuditoria('restauracion'))->toBe([]);
    });

    it('el líder no restaura (403) y un coordinador no restaura lo ajeno (404)', function () {
        $lider = Usuario::factory()->lider()->create();

        restaurarReferido($lider, Referido::factory()->de($lider)->descartado()->create())->assertForbidden();
        restaurarReferido(Usuario::factory()->coordinador()->create(), Referido::factory()->descartado()->create())->assertNotFound();
    });

    it('el soporte no se salta el conflicto', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create(['cedula' => '1234567']);

        restaurarReferido(Usuario::factory()->soporte()->create(), Referido::factory()->de($lider)->descartado()->create(['cedula' => '1234567']))
            ->assertSessionHasErrors('cedula');
    });
});

describe('RF-REF-09 Eliminar definitivamente', function () {
    it('el admin elimina un registro activo o descartado', function (bool $descartado) {
        $fabrica = Referido::factory();
        $referido = ($descartado ? $fabrica->descartado() : $fabrica)->create(['cedula' => '1234567']);
        $admin = Usuario::factory()->admin()->create();

        $respuesta = eliminarReferido($admin, $referido);

        $respuesta->assertRedirect(route('referidos.index'))->assertSessionHasNoErrors();
        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Registro eliminado'])
            ->and(Referido::query()->find($referido->id))->toBeNull()
            ->and(detallesDeAuditoria('eliminacion_definitiva'))->toBe(["referido #{$referido->id}, cédula 1234567"]);
        assertDatabaseHas('auditoria', ['accion' => 'eliminacion_definitiva', 'usuario_id' => $admin->id]);
    })->with(['activo' => [false], 'descartado' => [true]]);

    it('el coordinador, el líder, el testigo y el encuestador no eliminan (403)', function (string $rol) {
        $usuario = Usuario::factory()->{$rol}()->create();
        $dueno = in_array($rol, ['testigo', 'encuestador'], true) ? Usuario::factory()->lider()->create() : $usuario;
        $referido = Referido::factory()->de($dueno)->create();

        eliminarReferido($usuario, $referido)->assertForbidden();

        expect(Referido::query()->find($referido->id))->not->toBeNull();
    })->with(['coordinador' => ['coordinador'], 'líder' => ['lider'], 'testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('un registro inexistente responde 404', function () {
        ingresarComo(Usuario::factory()->admin()->create())->delete('/referidos/999999')->assertNotFound();
    });

    it('el soporte elimina como cualquier administrador', function () {
        $referido = Referido::factory()->create();

        eliminarReferido(Usuario::factory()->soporte()->create(), $referido)->assertSessionHasNoErrors();

        expect(Referido::query()->find($referido->id))->toBeNull();
    });
});
