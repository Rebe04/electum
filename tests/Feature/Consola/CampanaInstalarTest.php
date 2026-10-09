<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

it('crea el administrador inicial con la clave configurada', function () {
    config(['campana.admin_clave_inicial' => 'Inicial123']);

    $codigo = Artisan::call('campana:instalar');
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('ADMINISTRADOR INICIAL CREADO')
        ->toContain('Contraseña: Inicial123')
        ->toContain('Guárdela. Se pedirá cambiarla al primer ingreso.');

    $admin = Usuario::query()->sole();
    expect($admin->codigo)->toBe('A-001')
        ->and($admin->nombre)->toBe('Administrador')
        ->and($admin->usuario)->toBe('admin')
        ->and($admin->rol)->toBe(Rol::Admin)
        ->and($admin->cambiar_clave)->toBeTrue()
        ->and(Hash::check('Inicial123', $admin->password))->toBeTrue();

    $a = Auditoria::query()->sole();
    expect($a->accion)->toBe('admin_inicial_creado')->and($a->detalle)->toBe('usuario admin')->and($a->usuario_id)->toBeNull();
});

it('sin clave configurada genera una temporal y la muestra una vez', function () {
    config(['campana.admin_clave_inicial' => '']);

    Artisan::call('campana:instalar');
    preg_match('/Contraseña: ([A-Za-z0-9]{5}-[A-Za-z0-9]{5})/', Artisan::output(), $m);

    expect($m[1] ?? null)->not->toBeNull()
        ->and(Hash::check($m[1] ?? '', Usuario::query()->sole()->password))->toBeTrue();
});

it('no hace nada si ya existe un administrador', function () {
    Usuario::factory()->admin()->inactivo()->create();

    $codigo = Artisan::call('campana:instalar');
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('Ya existe un administrador. No se hizo ningún cambio.')
        ->and(str_contains($salida, 'ADMINISTRADOR INICIAL CREADO'))->toBeFalse()
        ->and(str_contains($salida, 'Contraseña:'))->toBeFalse()
        ->and(Usuario::query()->count())->toBe(1)->and(Auditoria::query()->count())->toBe(0);
});

it('falla sin tocar nada si "admin" ya lo usa otra cuenta', function () {
    Usuario::factory()->create(['usuario' => 'ADMIN']);

    $codigo = Artisan::call('campana:instalar');
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('php artisan campana:crear-admin')
        ->and(Usuario::query()->count())->toBe(1)
        ->and(Auditoria::query()->count())->toBe(0);
});
