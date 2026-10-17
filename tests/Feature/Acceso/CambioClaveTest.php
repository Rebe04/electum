<?php

declare(strict_types=1);

use App\Events\ClaveCambiada;
use App\Models\Auditoria;
use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;
use function Pest\Laravel\travel;

/**
 * Datos del formulario de cambio de contraseña.
 *
 * @return array<string, string>
 */
function cambioDeClave(string $nueva = 'Nueva2026x', string $actual = UsuarioFactory::CLAVE, ?string $confirmacion = null): array
{
    return [
        'current_password' => $actual,
        'password' => $nueva,
        'password_confirmation' => $confirmacion ?? $nueva,
    ];
}

/** El intento rechazado no tocó la cuenta: misma clave, misma obligación y sin auditoría. */
function sinCambioDeClave(Usuario $usuario): void
{
    $antes = $usuario->password;
    $usuario->refresh();

    expect($usuario->password)->toBe($antes)
        ->and(Hash::check(UsuarioFactory::CLAVE, $usuario->password))->toBeTrue()
        ->and($usuario->cambiar_clave)->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'cambio_clave')->exists())->toBeFalse();
}

describe('RF-AUT-05 Cambio de contraseña', function () {
    it('rechaza la contraseña actual errada en su propio campo', function () {
        $u = Usuario::factory()->conClaveTemporal()->create();

        ingresarComo($u)->put(route('clave.update'), cambioDeClave(actual: 'Otra2026x'))
            ->assertInvalid(['current_password' => 'La contraseña actual no es correcta.'])
            ->assertValid(['password']);

        sinCambioDeClave($u);
    });

    it('exige la política de contraseña con su mensaje en español', function (string $nueva, string $mensaje) {
        $u = Usuario::factory()->conClaveTemporal()->create();

        ingresarComo($u)->put(route('clave.update'), cambioDeClave($nueva))
            ->assertInvalid(['password' => $mensaje])
            ->assertValid(['current_password']);

        sinCambioDeClave($u);
    })->with([
        '7 caracteres' => ['abcd123', 'La nueva contraseña debe tener al menos 8 caracteres.'],
        'sin números' => ['solamenteletras', 'La nueva contraseña debe contener al menos un número.'],
        'sin letras' => ['1234567890', 'La nueva contraseña debe contener al menos una letra.'],
        'número que no es dígito (²)' => ['abcdefg²', 'La nueva contraseña debe contener al menos un número.'],
        'número que no es dígito (½)' => ['abcdefg½', 'La nueva contraseña debe contener al menos un número.'],
        '201 caracteres' => [str_repeat('a1', 100).'a', 'La nueva contraseña debe tener como máximo 200 caracteres.'],
    ]);

    it('acepta 8 y 200 caracteres en los límites', function (string $nueva) {
        $u = Usuario::factory()->create();

        ingresarComo($u)->put(route('clave.update'), cambioDeClave($nueva))->assertValid();

        expect(Hash::check($nueva, $u->refresh()->password))->toBeTrue();
    })->with([
        '8 caracteres' => ['abcd1234'],
        '200 caracteres' => [str_repeat('a1', 100)],
    ]);

    it('sus mensajes de "nueva contraseña" no se aplican a otros campos password', function () {
        $errores = validator(['password' => 'abc'], ['password' => ['min:8', 'confirmed']])->errors()->all();

        expect(implode(' ', $errores))->not->toContain('nueva contraseña');
    });

    it('acepta letras con tilde y la ñ', function () {
        $u = Usuario::factory()->create();

        ingresarComo($u)->put(route('clave.update'), cambioDeClave('contraseña1'))->assertValid();

        expect(Hash::check('contraseña1', $u->refresh()->password))->toBeTrue();
    });

    it('rechaza una nueva igual a la actual', function () {
        $u = Usuario::factory()->conClaveTemporal()->create();

        ingresarComo($u)->put(route('clave.update'), cambioDeClave(UsuarioFactory::CLAVE))
            ->assertInvalid(['password' => 'La nueva contraseña debe ser diferente de la actual.']);

        sinCambioDeClave($u);
    });

    it('rechaza una confirmación distinta en el servidor', function () {
        $u = Usuario::factory()->conClaveTemporal()->create();

        ingresarComo($u)->put(route('clave.update'), cambioDeClave('Nueva2026x', confirmacion: 'Nueva2026y'))
            ->assertInvalid(['password' => 'La nueva contraseña y su confirmación no coinciden.']);

        sinCambioDeClave($u);
    });

    it('con el cambio obligatorio guarda, quita la obligación, audita, avisa y va al inicio', function () {
        $u = Usuario::factory()->conClaveTemporal()->create();

        ingresarComo($u)->from(route('clave.edit'))->put(route('clave.update'), cambioDeClave('Ñandú2026x'))
            ->assertValid()
            ->assertRedirect(route('inicio'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Contraseña actualizada.']);

        $u->refresh();
        expect(Hash::check('Ñandú2026x', $u->password))->toBeTrue()
            ->and($u->cambiar_clave)->toBeFalse()
            ->and(Auditoria::query()->where('accion', 'cambio_clave')->sole()->usuario_id)->toBe($u->id);
    });

    it('sin cambio obligatorio vuelve a la página anterior con el aviso', function () {
        $u = Usuario::factory()->create();

        ingresarComo($u)->from(url('/cuenta'))->put(route('clave.update'), cambioDeClave())
            ->assertRedirect(url('/cuenta'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Contraseña actualizada.']);

        expect(Hash::check('Nueva2026x', $u->refresh()->password))->toBeTrue();
    });

    it('dispara ClaveCambiada con la cuenta que cambió su contraseña', function () {
        Event::fake([ClaveCambiada::class]);
        $u = Usuario::factory()->create();

        ingresarComo($u)->put(route('clave.update'), cambioDeClave())->assertValid();

        Event::assertDispatchedTimes(ClaveCambiada::class, 1);
        Event::assertDispatched(ClaveCambiada::class, fn (ClaveCambiada $e) => $e->usuario->is($u));
    });

    it('no recorta los espacios de la contraseña actual ni de la nueva', function () {
        $u = Usuario::factory()->create(['password' => ' Clave2026 ']);

        ingresarComo($u)->put(route('clave.update'), cambioDeClave('  Nueva 2026  ', actual: 'Clave2026'))
            ->assertInvalid(['current_password']);

        ingresarComo($u)->put(route('clave.update'), cambioDeClave('  Nueva 2026  ', actual: ' Clave2026 '))
            ->assertValid();

        $u->refresh();
        expect(Hash::check('  Nueva 2026  ', $u->password))->toBeTrue()
            ->and(Hash::check('Nueva 2026', $u->password))->toBeFalse();
    });

    it('con un error vuelve a la pantalla con el error en su campo', function () {
        $u = Usuario::factory()->conClaveTemporal()->create();

        ingresarComo($u)->from(route('clave.edit'))->put(route('clave.update'), cambioDeClave(actual: 'mala'))
            ->assertRedirect(route('clave.edit'));

        get(route('clave.edit'))->assertInertia(fn (Assert $p) => $p
            ->component('auth/cambiar-clave')
            ->where('errors.current_password', 'La contraseña actual no es correcta.'));
    });

    it('limita a 6 intentos por minuto: el 7.º no llega a la validación ni a la contraseña', function () {
        $u = Usuario::factory()->conClaveTemporal()->create();

        foreach (range(1, 6) as $_) {
            ingresarComo($u)->put(route('clave.update'), cambioDeClave(actual: 'mala'))
                ->assertInvalid(['current_password']);
        }

        // Con la contraseña actual correcta: si llegara al controlador, la cambiaría y auditaría.
        ingresarComo($u)->put(route('clave.update'), cambioDeClave())
            ->assertTooManyRequests()
            ->assertSessionHasNoErrors();
        sinCambioDeClave($u);

        // El envío Inertia recibe la página de error 429 (no una respuesta sin estilos).
        ingresarComo($u)->withHeaders(cabecerasInertia())->put(route('clave.update'), cambioDeClave())
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('component', 'error')
            ->assertJsonPath('props.status', 429);
        sinCambioDeClave($u);

        travel(61)->seconds();
        ingresarComo($u)->put(route('clave.update'), cambioDeClave())->assertValid();
        expect(Hash::check('Nueva2026x', $u->refresh()->password))->toBeTrue();
    });
});

describe('RF-AUT-04 Cambio de contraseña obligatorio', function () {
    it('muestra la pantalla solo si el cambio está pendiente', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create())->get(route('clave.edit'))
            ->assertInertia(fn (Assert $p) => $p->component('auth/cambiar-clave'));

        ingresarComo(Usuario::factory()->create())->get(route('clave.edit'))->assertRedirect(route('inicio'));
    });

    it('permite salir con el cambio pendiente', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create())->post(route('logout'))
            ->assertRedirect(route('login'));
    });
});
