<?php

declare(strict_types=1);

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** @return TestResponse<Response> */
function cambiarEstado(Usuario $quien, Usuario $usuario, mixed $activo): TestResponse
{
    return ingresarComo($quien)
        ->from(route('usuarios.index'))
        ->put(route('usuarios.estado', $usuario), ['activo' => $activo]);
}

describe('RF-USU-09 Activar o desactivar a otro administrador', function () {
    it('un admin desactiva a otro admin: pierde sus sesiones, se audita y se avisa', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        $otro = Usuario::factory()->admin()->create(['codigo' => 'A-002']);
        sesionEnBase($otro, 5);

        $respuesta = cambiarEstado($admin, $otro, false)->assertRedirect(route('usuarios.index'));

        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Usuario desactivado'])
            ->and($otro->refresh()->activo)->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $otro->id)->count())->toBe(0)
            ->and(detallesDeAuditoria('usuario_editado'))->toBe(['A-002: estado: activo → inactivo']);
    });

    it('y lo vuelve a activar', function () {
        $otro = Usuario::factory()->admin()->create(['codigo' => 'A-002', 'activo' => false]);

        $respuesta = cambiarEstado(Usuario::factory()->admin()->create(), $otro, true);

        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Usuario activado'])
            ->and($otro->refresh()->activo)->toBeTrue()
            ->and(detallesDeAuditoria('usuario_editado'))->toBe(['A-002: estado: inactivo → activo']);
    });

    it('no cambia nada más del otro admin: editarlo sigue siendo solo del soporte (RN-20)', function () {
        $otro = Usuario::factory()->admin()->create(['codigo' => 'A-002', 'nombre' => 'Marta Ruiz']);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('usuarios.estado', $otro), ['activo' => false, 'nombre' => 'Otra', 'rol' => 'lider', 'codigo' => 'A-009'])
            ->assertSessionHasNoErrors();

        expect($otro->refresh()->only(['codigo', 'nombre', 'activo']))->toBe(['codigo' => 'A-002', 'nombre' => 'Marta Ruiz', 'activo' => false])
            ->and($otro->rol->value)->toBe('admin');
    });

    it('nadie se desactiva a sí mismo (403)', function () {
        $admin = Usuario::factory()->admin()->create();

        cambiarEstado($admin, $admin, false)->assertForbidden();

        expect($admin->refresh()->activo)->toBeTrue();
    });

    it('solo aplica a administradores: a los demás se los desactiva desde Editar (403)', function () {
        $lider = Usuario::factory()->lider()->create();

        cambiarEstado(Usuario::factory()->admin()->create(), $lider, false)->assertForbidden();

        expect($lider->refresh()->activo)->toBeTrue();
    });

    it('el soporte también puede', function () {
        $otro = Usuario::factory()->admin()->create();

        cambiarEstado(Usuario::factory()->soporte()->create(), $otro, false)->assertSessionHasNoErrors();

        expect($otro->refresh()->activo)->toBeFalse();
    });

    it('para un admin, los testigos y el soporte no existen (404)', function () {
        $admin = Usuario::factory()->admin()->create();

        cambiarEstado($admin, Usuario::factory()->testigo()->create(), false)->assertNotFound();
        cambiarEstado($admin, Usuario::factory()->soporte()->create(), false)->assertNotFound();
    });

    it('rechaza a quien no es administrador (403)', function (string $rol) {
        cambiarEstado(Usuario::factory()->{$rol}()->create(), Usuario::factory()->admin()->create(), false)->assertForbidden();
    })->with(['coordinador', 'lider', 'encuestador']);

    it('exige indicar si queda activo', function (mixed $valor) {
        $otro = Usuario::factory()->admin()->create();

        cambiarEstado(Usuario::factory()->admin()->create(), $otro, $valor)->assertSessionHasErrors('activo');

        expect($otro->refresh()->activo)->toBeTrue();
    })->with([null, 'tal vez']);
});
