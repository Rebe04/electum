<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\assertGuest;
use function Pest\Laravel\post;

function claveImpresa(string $salida): string
{
    preg_match('/Contraseña temporal: ([A-Za-z0-9]{5}-[A-Za-z0-9]{5})/', $salida, $m);

    return $m[1] ?? '';
}

it('crea un administrador nuevo con el siguiente código', function () {
    Usuario::factory()->admin()->create(['codigo' => 'A-001']);

    Artisan::call('campana:crear-admin', ['usuario' => 'jefa', 'nombre' => 'Jefa de Campaña']);

    $salida = Artisan::output();
    expect($salida)->toContain('Administrador "jefa" creado con código A-002.')
        ->toContain('Se pedirá cambiarla al primer ingreso.');
    $u = Usuario::query()->where('usuario', 'jefa')->sole();
    expect($u->codigo)->toBe('A-002')->and($u->nombre)->toBe('Jefa de Campaña')
        ->and($u->rol)->toBe(Rol::Admin)->and($u->cambiar_clave)->toBeTrue()
        ->and(Hash::check(claveImpresa($salida), $u->password))->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'admin_creado_consola')->value('detalle'))->toBe('jefa');
});

it('sin argumentos usa admin y Administrador', function () {
    Artisan::call('campana:crear-admin');

    expect(Usuario::query()->where('usuario', 'admin')->value('nombre'))->toBe('Administrador');
});

it('restablece una cuenta existente, la vuelve admin y la desbloquea', function () {
    $coord = Usuario::factory()->coordinador()->create();
    $u = Usuario::factory()->lider($coord)->inactivo()->create(['usuario' => 'L-001']);
    RateLimiter::hit(LoginRequest::claveBloqueo('L-001'), LoginRequest::SEGUNDOS_BLOQUEO);
    RateLimiter::hit(LoginRequest::claveLimite('L-001'), LoginRequest::SEGUNDOS_BLOQUEO);

    Artisan::call('campana:crear-admin', ['usuario' => 'l-001']);

    $salida = Artisan::output();
    expect($salida)->toContain('Contraseña restablecida para "l-001" (ahora es administrador).');
    $u->refresh();
    expect($u->rol)->toBe(Rol::Admin)->and($u->activo)->toBeTrue()->and($u->cambiar_clave)->toBeTrue()
        ->and(LoginRequest::bloqueada('L-001'))->toBeFalse()
        ->and(RateLimiter::attempts(LoginRequest::claveLimite('L-001')))->toBe(0)
        ->and($u->coordinador_id)->toBeNull()
        ->and(Hash::check(claveImpresa($salida), $u->password))->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'admin_restablecido_consola')->value('detalle'))->toBe('l-001');
});

it('desbloquea la cuenta que bloqueó el ingreso real', function () {
    Usuario::factory()->create(['usuario' => 'L-001', 'codigo' => 'L-001']);

    foreach (range(1, LoginRequest::MAX_INTENTOS) as $_) {
        post(route('login.store'), ['usuario' => 'l-001', 'password' => 'mala']);
    }
    expect(LoginRequest::bloqueada('L-001'))->toBeTrue();

    Artisan::call('campana:crear-admin', ['usuario' => 'L-001']);
    $clave = claveImpresa(Artisan::output());

    expect(LoginRequest::bloqueada('l-001'))->toBeFalse();
    post(route('login.store'), ['usuario' => 'L-001', 'password' => $clave])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('inicio'));
});

it('las sesiones abiertas del administrador restablecido quedan fuera en su siguiente petición', function () {
    $admin = Usuario::factory()->admin()->create(['usuario' => 'admin']);
    sesionGuardadaDe($admin)->get(route('cuenta'))->assertOk();
    RateLimiter::hit(LoginRequest::claveLimite('admin'), LoginRequest::SEGUNDOS_BLOQUEO);

    Artisan::call('campana:crear-admin', ['usuario' => 'admin']);

    expect(RateLimiter::attempts(LoginRequest::claveLimite('admin')))->toBe(0);

    sesionGuardadaDe($admin)->get(route('inicio'))->assertRedirect(route('login'));
    assertGuest();
});
