<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function crearUsuario(array $datos, ?Usuario $como = null): TestResponse
{
    $como ??= Usuario::query()->where('codigo', 'A-001')->first() ?? Usuario::factory()->admin()->create(['codigo' => 'A-001']);

    return ingresarComo($como)
        ->from(route('usuarios.index'))
        ->post(route('usuarios.store'), $datos);
}

describe('RF-USU-03 Crear usuario', function () {
    it('crea un líder con código automático, clave temporal y credenciales de una sola vez', function () {
        $respuesta = crearUsuario(['rol' => 'lider', 'nombre' => '  Ana   Pérez ', 'codigo' => '', 'telefono' => '']);

        $respuesta->assertRedirect(route('usuarios.index'))->assertSessionHasNoErrors();
        $usuario = Usuario::query()->where('codigo', 'L-001')->sole();
        $credenciales = flashInertia($respuesta, 'credenciales');

        expect($usuario->usuario)->toBe('L-001')
            ->and($usuario->nombre)->toBe('Ana Pérez')
            ->and($usuario->rol)->toBe(Rol::Lider)
            ->and($usuario->activo)->toBeTrue()
            ->and($usuario->cambiar_clave)->toBeTrue()
            ->and($usuario->telefono)->toBeNull()
            ->and($credenciales)->toMatchArray(['titulo' => 'Usuario L-001 creado', 'usuario' => 'L-001'])
            ->and($credenciales['clave'])->toMatch('/^[a-zA-Z2-9]{5}-[a-zA-Z2-9]{5}$/')
            ->and(Hash::check($credenciales['clave'], $usuario->password))->toBeTrue()
            ->and(detallesDeAuditoria('usuario_creado'))->toBe(['L-001 (Líder) Ana Pérez']);
    });

    it('si el código automático choca con el índice único, reintenta la alta', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        $intentos = 0;
        Usuario::creating(function () use (&$intentos): void {
            if ($intentos++ === 0) {
                // Simula otra alta simultánea con el mismo código: el insert choca y se revierte.
                DB::table('usuarios')->insert(['codigo' => 'L-001', 'usuario' => 'x-carrera', 'nombre' => 'Carrera', 'password' => 'x', 'rol' => 'lider']);
            }
        });

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez'], $admin)->assertSessionHasNoErrors();
        Usuario::flushEventListeners();

        expect($intentos)->toBe(2)
            ->and(Usuario::query()->where('nombre', 'Ana Pérez')->value('codigo'))->toBe('L-001');
    });

    it('usa el código escrito, en mayúsculas, también como usuario', function () {
        crearUsuario(['rol' => 'coordinador', 'nombre' => 'Carla Gómez', 'codigo' => ' zona-norte ']);

        expect(Usuario::query()->where('codigo', 'ZONA-NORTE')->value('usuario'))->toBe('ZONA-NORTE');
    });

    it('numera cada rol con su prefijo', function (string $rol, string $codigo) {
        Usuario::factory()->lider()->create(['codigo' => 'L-004']);

        crearUsuario(['rol' => $rol, 'nombre' => 'Persona Nueva'])->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Persona Nueva')->value('codigo'))->toBe($codigo);
    })->with([
        ['lider', 'L-005'],
        ['coordinador', 'C-001'],
        ['encuestador', 'E-001'],
        ['admin', 'A-002'],
    ]);

    it('rechaza un código con formato no válido', function (string $codigo) {
        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez', 'codigo' => $codigo])
            ->assertSessionHasErrors(['codigo' => 'El código solo admite letras, números y guiones, y empieza por letra o número (máximo 20).']);
    })->with(['-L1', 'L 001', 'L_001', 'Ñ-1', str_repeat('A', 21)]);

    it('rechaza un código que ya existe como código o como usuario, sin distinguir mayúsculas', function (string $codigo) {
        Usuario::factory()->admin()->create(['codigo' => 'A-009', 'usuario' => 'admin']);
        Usuario::factory()->lider()->create(['codigo' => 'L-007']);

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez', 'codigo' => $codigo])
            ->assertSessionHasErrors(['codigo' => 'El código '.mb_strtoupper($codigo).' ya existe.']);
    })->with(['l-007', 'ADMIN']);

    it('valida el nombre y normaliza el teléfono', function () {
        crearUsuario(['rol' => 'lider', 'nombre' => 'An', 'telefono' => '12'])
            ->assertSessionHasErrors(['nombre', 'telefono']);

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez', 'telefono' => '+57 (300) 123-4567'])
            ->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Ana Pérez')->value('telefono'))->toBe('3001234567');
    });

    it('asigna un coordinador activo solo a un líder', function () {
        $coordinador = Usuario::factory()->coordinador()->create();

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez', 'coordinador_id' => $coordinador->id]);
        crearUsuario(['rol' => 'encuestador', 'nombre' => 'Eva Sáenz', 'coordinador_id' => $coordinador->id]);

        expect(Usuario::query()->where('nombre', 'Ana Pérez')->value('coordinador_id'))->toBe($coordinador->id)
            ->and(Usuario::query()->where('nombre', 'Eva Sáenz')->value('coordinador_id'))->toBeNull();
    });

    it('rechaza un coordinador inactivo o que no es coordinador', function (string $caso) {
        $coordinador = match ($caso) {
            'inactivo' => Usuario::factory()->coordinador()->inactivo()->create(),
            default => Usuario::factory()->lider()->create(),
        };

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez', 'coordinador_id' => $coordinador->id])
            ->assertSessionHasErrors(['coordinador_id' => 'Elija un coordinador activo.']);
    })->with(['inactivo', 'líder']);

    it('no crea testigos ni roles desconocidos', function (string $rol) {
        crearUsuario(['rol' => $rol, 'nombre' => 'Ana Pérez'])->assertSessionHasErrors('rol');
    })->with(['testigo', 'superadmin', '']);

    it('no permite crear la marca de soporte desde la pantalla', function () {
        crearUsuario(['rol' => 'admin', 'nombre' => 'Otra Persona', 'soporte' => true])->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Otra Persona')->value('soporte'))->toBeFalse();
    });

    it('un administrador puede crear otro administrador', function () {
        crearUsuario(['rol' => 'admin', 'nombre' => 'Segunda Admin'])->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Segunda Admin')->value('rol'))->toBe(Rol::Admin);
    });

    it('solo el administrador crea usuarios (403)', function (string $rol) {
        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez'], Usuario::factory()->{$rol}()->create())->assertForbidden();

        expect(Usuario::query()->where('nombre', 'Ana Pérez')->exists())->toBeFalse();
    })->with(['coordinador', 'lider', 'encuestador']);
});
