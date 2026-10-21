<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

describe('RN-20 Usuario de soporte en la base', function () {
    it('solo puede existir un usuario de soporte', function () {
        Usuario::factory()->soporte()->create();

        expect(fn () => Usuario::factory()->admin()->create()->forceFill(['soporte' => true])->save())
            ->toThrow(QueryException::class);
    });

    it('la marca de soporte solo existe en un administrador activo', function (array $cambio) {
        $soporte = Usuario::factory()->soporte()->create();

        expect(fn () => $soporte->forceFill($cambio)->save())->toThrow(QueryException::class);
    })->with([
        'otro rol' => [['rol' => Rol::Coordinador]],
        'inactivo' => [['activo' => false]],
    ]);
});

describe('RF-AUT-10 campana:soporte', function () {
    it('crea el usuario de soporte con código SOPORTE y clave temporal', function () {
        Usuario::factory()->admin()->create(['codigo' => 'A-001']);

        expect(Artisan::call('campana:soporte'))->toBe(0);

        $salida = Artisan::output();
        $soporte = Usuario::query()->where('soporte', true)->sole();
        expect($salida)->toContain('Usuario de soporte "soporte" creado.')
            ->and($soporte->codigo)->toBe('SOPORTE')
            ->and($soporte->usuario)->toBe('soporte')
            ->and($soporte->nombre)->toBe('Soporte')
            ->and($soporte->rol)->toBe(Rol::Admin)
            ->and($soporte->activo)->toBeTrue()
            ->and($soporte->cambiar_clave)->toBeTrue()
            ->and(Hash::check(claveImpresa($salida), $soporte->password))->toBeTrue()
            ->and(detallesDeAuditoria('soporte_creado_consola'))->toBe(['soporte']);
    });

    it('acepta otro nombre', function () {
        Artisan::call('campana:soporte', ['nombre' => 'Equipo técnico']);

        expect(Usuario::query()->where('soporte', true)->value('nombre'))->toBe('Equipo técnico');
    });

    it('si ya existe, le pone una clave temporal nueva y lo desbloquea', function () {
        $soporte = Usuario::factory()->soporte()->create(['cambiar_clave' => false]);
        RateLimiter::hit(LoginRequest::claveBloqueo('soporte'), LoginRequest::SEGUNDOS_BLOQUEO);

        expect(Artisan::call('campana:soporte'))->toBe(0);

        $salida = Artisan::output();
        $soporte->refresh();
        expect($salida)->toContain('Contraseña restablecida para el usuario de soporte "soporte".')
            ->and($soporte->cambiar_clave)->toBeTrue()
            ->and(Hash::check(claveImpresa($salida), $soporte->password))->toBeTrue()
            ->and(LoginRequest::bloqueada('soporte'))->toBeFalse()
            ->and(Usuario::query()->where('soporte', true)->count())->toBe(1)
            ->and(detallesDeAuditoria('soporte_restablecido_consola'))->toBe(['soporte']);
    });

    it('falla sin cambiar nada si otra cuenta tiene el código o el usuario', function (array $datos) {
        $otra = Usuario::factory()->lider()->create($datos);

        expect(Artisan::call('campana:soporte'))->toBe(1)
            ->and(Artisan::output())->toContain('Ya existe otra cuenta con el código SOPORTE o el usuario "soporte".')
            ->and(Usuario::query()->where('soporte', true)->exists())->toBeFalse()
            ->and($otra->fresh()?->rol)->toBe(Rol::Lider)
            ->and(Auditoria::query()->count())->toBe(0);
    })->with([
        'código' => [['codigo' => 'soporte']],
        'usuario' => [['usuario' => 'SOPORTE']],
    ]);
});

describe('RN-20 El soporte está oculto y por encima de los administradores', function () {
    it('no aparece en Usuarios, ni para un admin ni para sí mismo', function (string $quien) {
        $soporte = Usuario::factory()->soporte()->create();
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);

        $filas = ingresarComo($quien === 'soporte' ? $soporte : $admin)->get(route('usuarios.index'))->inertiaProps('filas');

        expect(array_column($filas, 'codigo'))->toBe(['A-001']);
    })->with(['admin', 'soporte']);

    it('un admin no edita a otro admin: solo lo activa, lo desactiva o le cierra las sesiones', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        Usuario::factory()->admin()->create(['codigo' => 'A-002']);
        Usuario::factory()->lider()->create(['codigo' => 'L-001']);

        $puede = array_column(ingresarComo($admin)->get(route('usuarios.index'))->inertiaProps('filas'), 'puede', 'codigo');

        expect($puede)->toBe([
            'A-001' => ['editar' => true, 'restablecer' => false, 'cerrar_sesiones' => true, 'estado' => false, 'ficha' => false],
            'A-002' => ['editar' => false, 'restablecer' => false, 'cerrar_sesiones' => true, 'estado' => true, 'ficha' => false],
            'L-001' => ['editar' => true, 'restablecer' => true, 'cerrar_sesiones' => true, 'estado' => false, 'ficha' => true],
        ]);
    });

    it('el soporte puede modificar a cualquier admin', function () {
        $soporte = Usuario::factory()->soporte()->create();
        Usuario::factory()->admin()->create(['codigo' => 'A-001']);

        $puede = array_column(ingresarComo($soporte)->get(route('usuarios.index'))->inertiaProps('filas'), 'puede', 'codigo');

        expect($puede['A-001'])->toBe(['editar' => true, 'restablecer' => true, 'cerrar_sesiones' => true, 'estado' => true, 'ficha' => false]);
    });

    it('el coordinador solo puede restablecer la contraseña de sus líderes', function () {
        $coordinador = Usuario::factory()->coordinador()->create();
        Usuario::factory()->lider($coordinador)->create(['codigo' => 'L-001']);

        $puede = array_column(ingresarComo($coordinador)->get(route('usuarios.index'))->inertiaProps('filas'), 'puede', 'codigo');

        expect($puede['L-001'])->toBe(['editar' => false, 'restablecer' => true, 'cerrar_sesiones' => false, 'estado' => false, 'ficha' => true]);
    });
});
