<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

/**
 * Cuenta importada del sistema anterior: el hash se escribe tal cual, sin el cast `hashed`.
 *
 * @param  array<string, mixed>  $atributos
 */
function cuentaHeredada(array $atributos = []): Usuario
{
    $u = Usuario::factory()->create($atributos);
    DB::table('usuarios')->where('id', $u->id)->update(['password' => HEREDADA_CLAVE]);

    return $u->refresh();
}

describe('RF-SIS-10 Ingreso con la clave del sistema anterior', function () {
    it('entra con su clave de siempre y queda guardada con Argon2id', function () {
        $u = cuentaHeredada();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'ClaveVieja2026'])
            ->assertRedirect(route('inicio'));

        $nuevo = (string) DB::table('usuarios')->where('id', $u->id)->value('password');
        assertAuthenticatedAs($u);
        expect(password_get_info($nuevo)['algoName'])->toBe('argon2id')
            ->and(Hash::check('ClaveVieja2026', $nuevo))->toBeTrue()
            ->and(Auditoria::query()->where('accion', 'inicio_sesion')->where('usuario_id', $u->id)->exists())->toBeTrue();
    });

    it('con la clave errada no entra, audita el fallo y el hash anterior queda igual', function () {
        $u = cuentaHeredada();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'otra-clave'])
            ->assertSessionHasErrors(['usuario' => __('auth.failed')]);

        assertGuest();
        expect(DB::table('usuarios')->where('id', $u->id)->value('password'))->toBe(HEREDADA_CLAVE)
            ->and(Auditoria::query()->where('accion', 'login_fallido')->where('usuario_id', $u->id)->exists())->toBeTrue();
    });

    it('una cuenta inactiva con clave heredada no entra', function () {
        $u = cuentaHeredada(['activo' => false]);

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'ClaveVieja2026'])
            ->assertSessionHasErrors('usuario');

        assertGuest();
    });

    it('un hash heredado dañado responde como clave errada, sin error del servidor', function () {
        $u = Usuario::factory()->create();
        DB::table('usuarios')->where('id', $u->id)->update(['password' => 'scrypt$dañado']);

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'ClaveVieja2026'])
            ->assertSessionHasErrors(['usuario' => __('auth.failed')]);

        assertGuest();
    });

    it('con clave temporal heredada entra y lleva a cambiarla', function () {
        $u = cuentaHeredada(['cambiar_clave' => true]);

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'ClaveVieja2026'])
            ->assertRedirect(route('inicio'));

        get(route('inicio'))->assertRedirect(route('clave.edit'));
    });
});
