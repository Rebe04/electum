<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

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

it('restablece una cuenta existente, la vuelve admin, la desbloquea y cierra sus sesiones', function () {
    $coord = Usuario::factory()->coordinador()->create();
    $u = Usuario::factory()->lider($coord)->inactivo()->create(['usuario' => 'L-001']);
    $limite = LoginRequest::claveLimite('L-001');
    foreach (range(1, LoginRequest::MAX_INTENTOS) as $_) {
        RateLimiter::hit($limite, LoginRequest::SEGUNDOS_BLOQUEO);
    }
    DB::table('sessions')->insert(['id' => 'x', 'user_id' => $u->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    Artisan::call('campana:crear-admin', ['usuario' => 'l-001']);

    $salida = Artisan::output();
    expect($salida)->toContain('Contraseña restablecida para "l-001" (ahora es administrador).');
    $u->refresh();
    expect($u->rol)->toBe(Rol::Admin)->and($u->activo)->toBeTrue()->and($u->cambiar_clave)->toBeTrue()
        ->and(RateLimiter::tooManyAttempts($limite, LoginRequest::MAX_INTENTOS))->toBeFalse()
        ->and($u->coordinador_id)->toBeNull()
        ->and(Hash::check(claveImpresa($salida), $u->password))->toBeTrue()
        ->and(DB::table('sessions')->count())->toBe(0)
        ->and(Auditoria::query()->where('accion', 'admin_restablecido_consola')->value('detalle'))->toBe('l-001');
});
