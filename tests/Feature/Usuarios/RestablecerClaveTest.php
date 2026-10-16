<?php

declare(strict_types=1);

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** @return TestResponse<Response> */
function restablecerClave(Usuario $quien, Usuario|int $usuario): TestResponse
{
    return ingresarComo($quien)
        ->from(route('usuarios.index'))
        ->post(route('usuarios.restablecer', $usuario));
}

describe('RF-USU-06 Restablecer contraseña', function () {
    it('genera una clave temporal, desbloquea la cuenta, cierra sus sesiones y la muestra una sola vez', function () {
        $admin = Usuario::factory()->admin()->create();
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001', 'usuario' => 'L-001', 'nombre' => 'Ana Pérez', 'cambiar_clave' => false]);
        RateLimiter::hit(LoginRequest::claveBloqueo('l-001'), LoginRequest::SEGUNDOS_BLOQUEO);
        sesionEnBase($lider, 5);
        sesionEnBase($lider, 60);

        $respuesta = restablecerClave($admin, $lider)->assertRedirect(route('usuarios.index'));
        $credenciales = flashInertia($respuesta, 'credenciales');
        $lider->refresh();

        expect($credenciales)->toMatchArray(['titulo' => 'Nueva contraseña temporal de L-001', 'usuario' => 'L-001'])
            ->and(is_array($credenciales) && Hash::check($credenciales['clave'], $lider->password))->toBeTrue()
            ->and($lider->cambiar_clave)->toBeTrue()
            ->and(LoginRequest::bloqueada('L-001'))->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $lider->id)->count())->toBe(0)
            ->and(detallesDeAuditoria('clave_restablecida'))->toBe(['L-001']);
    });

    it('el coordinador restablece la clave de sus líderes', function () {
        $coordinador = Usuario::factory()->coordinador()->create();
        $lider = Usuario::factory()->lider($coordinador)->create(['cambiar_clave' => false]);

        restablecerClave($coordinador, $lider)->assertSessionHasNoErrors();

        expect($lider->refresh()->cambiar_clave)->toBeTrue();
    });

    it('para el coordinador, quien no es su líder no existe (404)', function (Usuario $usuario) {
        $coordinador = Usuario::factory()->coordinador()->create();

        restablecerClave($coordinador, $usuario)->assertNotFound();

        expect(detallesDeAuditoria('clave_restablecida'))->toBe([]);
    })->with([
        'líder de otro coordinador' => fn () => Usuario::factory()->lider(Usuario::factory()->coordinador()->create())->create(),
        'líder sin coordinador' => fn () => Usuario::factory()->lider()->create(),
        'otro coordinador' => fn () => Usuario::factory()->coordinador()->create(),
        'administrador' => fn () => Usuario::factory()->admin()->create(),
        'encuestador' => fn () => Usuario::factory()->encuestador()->create(),
        'testigo' => fn () => Usuario::factory()->testigo()->create(),
        'soporte' => fn () => Usuario::factory()->soporte()->create(),
    ]);

    it('nadie restablece su propia clave (admin 403; el coordinador queda fuera de su alcance, 404)', function (string $rol, int $estado) {
        $usuario = Usuario::factory()->{$rol}()->create();

        restablecerClave($usuario, $usuario)->assertStatus($estado);
    })->with([['admin', 403], ['coordinador', 404]]);

    it('un admin no restablece la clave de otro admin (403); el soporte sí', function () {
        $admin = Usuario::factory()->admin()->create();
        $otro = Usuario::factory()->admin()->create(['cambiar_clave' => false]);

        restablecerClave($admin, $otro)->assertForbidden();
        expect($otro->refresh()->cambiar_clave)->toBeFalse();

        restablecerClave(Usuario::factory()->soporte()->create(), $otro)->assertSessionHasNoErrors();
        expect($otro->refresh()->cambiar_clave)->toBeTrue();
    });

    it('para un admin, los testigos, el soporte y un id inexistente no existen (404)', function () {
        $admin = Usuario::factory()->admin()->create();

        restablecerClave($admin, Usuario::factory()->testigo()->create())->assertNotFound();
        restablecerClave($admin, Usuario::factory()->soporte()->create())->assertNotFound();
        restablecerClave($admin, 999999)->assertNotFound();
    });

    it('rechaza a los roles sin la capacidad supervisar (403)', function (string $rol) {
        restablecerClave(Usuario::factory()->{$rol}()->create(), Usuario::factory()->lider()->create())->assertForbidden();
    })->with(['lider', 'encuestador', 'testigo']);
});
