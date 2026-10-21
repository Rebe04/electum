<?php

declare(strict_types=1);

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\withCookie;

/** @return TestResponse<Response> */
function cerrarSesiones(Usuario $quien, Usuario $usuario): TestResponse
{
    return ingresarComo($quien)
        ->from(route('usuarios.index'))
        ->post(route('usuarios.cerrar-sesiones', $usuario));
}

/** @return list<string> */
function sesionesDe(Usuario $usuario): array
{
    $ids = DB::table('sessions')->where('user_id', $usuario->id)->orderBy('id')->pluck('id')->all();

    return array_values(array_filter($ids, is_string(...)));
}

describe('RF-USU-07 Cerrar sesiones', function () {
    it('borra las sesiones del usuario, lo audita y avisa', function () {
        $admin = Usuario::factory()->admin()->create();
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);
        sesionEnBase($lider, 5);
        sesionEnBase($lider, 60);

        $respuesta = cerrarSesiones($admin, $lider)->assertRedirect(route('usuarios.index'));

        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Sesiones cerradas'])
            ->and(sesionesDe($lider))->toBe([])
            ->and(detallesDeAuditoria('sesiones_cerradas'))->toBe(['L-001']);
    });

    it('el admin cierra sus sesiones de otros dispositivos y conserva la actual', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        $actual = sesionEnBase($admin, 1);
        sesionEnBase($admin, 30);

        withCookie(config('session.cookie'), $actual)
            ->post(route('usuarios.cerrar-sesiones', $admin))
            ->assertRedirect();

        expect(sesionesDe($admin))->toBe([$actual])
            ->and(detallesDeAuditoria('sesiones_cerradas'))->toBe(['A-001']);
    });

    it('un admin cierra las sesiones de otro admin (decisión del 2026-10-20); el soporte también', function () {
        $otro = Usuario::factory()->admin()->create();
        sesionEnBase($otro, 5);

        cerrarSesiones(Usuario::factory()->admin()->create(), $otro)->assertSessionHasNoErrors();
        expect(sesionesDe($otro))->toBe([]);

        sesionEnBase($otro, 5);
        cerrarSesiones(Usuario::factory()->soporte()->create(), $otro)->assertSessionHasNoErrors();
        expect(sesionesDe($otro))->toBe([]);
    });

    it('para un admin, los testigos y el soporte no existen (404)', function () {
        $admin = Usuario::factory()->admin()->create();

        cerrarSesiones($admin, Usuario::factory()->testigo()->create())->assertNotFound();
        cerrarSesiones($admin, Usuario::factory()->soporte()->create())->assertNotFound();
    });

    it('rechaza a quien no es administrador (403)', function (string $rol) {
        $coordinador = Usuario::factory()->coordinador()->create();
        $quien = $rol === 'coordinador' ? $coordinador : Usuario::factory()->{$rol}()->create();

        cerrarSesiones($quien, Usuario::factory()->lider($coordinador)->create())->assertForbidden();
    })->with(['coordinador', 'lider', 'encuestador']);
});
