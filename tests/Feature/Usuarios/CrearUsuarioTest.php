<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\travelTo;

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

/**
 * Datos de la ficha de un líder o coordinador nuevo, válidos (RF-USU-03): en San Martín, con
 * puesto y barrio de la lista y una cédula distinta en cada llamada.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function fichaNueva(array $cambios = []): array
{
    $puesto = Puesto::query()->where('nombre', 'I.E. Central')->first()
        ?? Puesto::factory()->create(['nombre' => 'I.E. Central', 'municipio_id' => sanMartin()->id]);
    $barrio = Barrio::query()->where('nombre', 'Centro')->first() ?? Barrio::factory()->create(['nombre' => 'Centro']);

    return [
        'telefono' => '3001234567',
        'cedula' => (string) fake()->unique()->numberBetween(1_000_000, 99_999_999),
        'municipio_id' => $puesto->municipio_id,
        'puesto_id' => $puesto->id,
        'mesa' => '4',
        'barrio_id' => $barrio->id,
        'autorizacion_datos' => true,
        ...$cambios,
    ];
}

describe('RF-USU-03 Crear usuario', function () {
    it('crea un líder con código automático, clave temporal y credenciales de una sola vez', function () {
        $respuesta = crearUsuario(['rol' => 'lider', 'nombre' => '  Ana   Pérez ', 'codigo' => '', ...fichaNueva(['telefono' => '300 111 2233'])]);

        $respuesta->assertRedirect(route('usuarios.index'))->assertSessionHasNoErrors();
        $usuario = Usuario::query()->where('codigo', 'L-001')->sole();
        $credenciales = flashInertia($respuesta, 'credenciales');

        expect($usuario->usuario)->toBe('L-001')
            ->and($usuario->nombre)->toBe('Ana Pérez')
            ->and($usuario->rol)->toBe(Rol::Lider)
            ->and($usuario->activo)->toBeTrue()
            ->and($usuario->cambiar_clave)->toBeTrue()
            ->and($usuario->telefono)->toBe('3001112233')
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

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez', ...fichaNueva()], $admin)->assertSessionHasNoErrors();
        Usuario::flushEventListeners();

        expect($intentos)->toBe(2)
            ->and(Usuario::query()->where('nombre', 'Ana Pérez')->value('codigo'))->toBe('L-001');
    });

    it('usa el código escrito, en mayúsculas, también como usuario', function () {
        crearUsuario(['rol' => 'coordinador', 'nombre' => 'Carla Gómez', 'codigo' => ' zona-norte ', ...fichaNueva()]);

        expect(Usuario::query()->where('codigo', 'ZONA-NORTE')->value('usuario'))->toBe('ZONA-NORTE');
    });

    it('numera cada rol con su prefijo', function (string $rol, string $codigo) {
        Usuario::factory()->lider()->create(['codigo' => 'L-004']);

        crearUsuario(['rol' => $rol, 'nombre' => 'Persona Nueva', ...fichaNueva()])->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Persona Nueva')->value('codigo'))->toBe($codigo);
    })->with([
        ['lider', 'L-005'],
        ['coordinador', 'C-001'],
        ['encuestador', 'E-001'],
        ['almacenista', 'ALM-001'],
        ['coordinador_agenda', 'AG-001'],
        ['candidato', 'CAN-001'],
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
        crearUsuario(['rol' => 'lider', 'nombre' => 'An', ...fichaNueva(['telefono' => '12'])])
            ->assertSessionHasErrors(['nombre', 'telefono']);

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez', ...fichaNueva(['telefono' => '+57 (300) 123-4567'])])
            ->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Ana Pérez')->value('telefono'))->toBe('3001234567');
    });

    it('asigna un coordinador activo solo a un líder', function () {
        $coordinador = Usuario::factory()->coordinador()->create();

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez', 'coordinador_id' => $coordinador->id, ...fichaNueva()]);
        crearUsuario(['rol' => 'encuestador', 'nombre' => 'Eva Sáenz', 'coordinador_id' => $coordinador->id]);

        expect(Usuario::query()->where('nombre', 'Ana Pérez')->value('coordinador_id'))->toBe($coordinador->id)
            ->and(Usuario::query()->where('nombre', 'Eva Sáenz')->value('coordinador_id'))->toBeNull();
    });

    it('rechaza un coordinador inactivo o que no es coordinador', function (string $caso) {
        $coordinador = match ($caso) {
            'inactivo' => Usuario::factory()->coordinador()->inactivo()->create(),
            default => Usuario::factory()->lider()->create(),
        };

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez', 'coordinador_id' => $coordinador->id, ...fichaNueva()])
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

    it('el equipo se crea con su ficha completa, sin foto (2026-10-21: también agenda, almacén y encuestas)', function (string $rol) {
        travelTo(now());
        $datos = fichaNueva(['cedula' => '1.122.334', 'mesa' => ' 12A ']);

        crearUsuario(['rol' => $rol, 'nombre' => 'Ana María Pérez', ...$datos])->assertSessionHasNoErrors();

        $usuario = Usuario::query()->where('nombre', 'Ana María Pérez')->sole();
        expect($usuario->only(['cedula', 'telefono', 'municipio_id', 'puesto_id', 'mesa', 'barrio_id', 'autorizacion_datos']))->toBe([
            'cedula' => '1122334', 'telefono' => '3001234567', 'municipio_id' => $datos['municipio_id'], 'puesto_id' => $datos['puesto_id'],
            'mesa' => '12A', 'barrio_id' => $datos['barrio_id'], 'autorizacion_datos' => true,
        ])->and($usuario->foto)->toBeNull()
            ->and($usuario->ficha_actualizada?->toIso8601String())->toBe(now()->toIso8601String())
            ->and(detallesDeAuditoria('ficha_actualizada'))->toBe([]);
    })->with(['lider', 'coordinador', 'coordinador_agenda', 'almacenista', 'encuestador']);

    it('sin un dato de la ficha no se crea el líder', function (array $cambio, string $campo) {
        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana María Pérez', ...fichaNueva($cambio)])->assertSessionHasErrors($campo);

        expect(Usuario::query()->where('nombre', 'Ana María Pérez')->exists())->toBeFalse();
    })->with([
        'nombre corto para la ficha' => [['nombre' => 'Ana'], 'nombre'],
        'sin teléfono' => [['telefono' => ''], 'telefono'],
        'sin cédula' => [['cedula' => ''], 'cedula'],
        'cédula no válida' => [['cedula' => '12'], 'cedula'],
        'sin municipio' => [['municipio_id' => ''], 'municipio_id'],
        'sin puesto' => [['puesto_id' => ''], 'puesto_id'],
        'sin mesa' => [['mesa' => ' '], 'mesa'],
        'mesa larga' => [['mesa' => '12345678901'], 'mesa'],
        'sin barrio' => [['barrio_id' => ''], 'barrio_id'],
        'sin autorización' => [['autorizacion_datos' => false], 'autorizacion_datos'],
    ]);

    it('la cédula de la ficha no puede ser la de otro usuario', function () {
        Usuario::factory()->lider()->create(['cedula' => '1122334']);

        crearUsuario(['rol' => 'coordinador', 'nombre' => 'Carla Gómez', ...fichaNueva(['cedula' => '1122334'])])
            ->assertSessionHasErrors('cedula');
    });

    it('si dos altas toman la misma cédula al mismo tiempo, responde en la cédula', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        Usuario::creating(function (): void {
            DB::table('usuarios')->insert(['codigo' => 'X-1', 'usuario' => 'x-carrera', 'nombre' => 'Carrera', 'password' => 'x', 'rol' => 'lider', 'cedula' => '1122334']);
        });

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana María Pérez', ...fichaNueva(['cedula' => '1122334'])], $admin)
            ->assertSessionHasErrors('cedula');
        Usuario::flushEventListeners();
    });

    it('el barrio de la ficha sigue la regla de RF-REF-02 (escrito si el municipio no tiene barrios)', function () {
        $sinBarrios = ['municipio_id' => granada()->id, 'puesto_id' => null, 'puesto_texto' => 'Escuela Rural', 'barrio_id' => null, 'barrio_texto' => 'Vereda La Cumbre'];

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana María Pérez', ...fichaNueva($sinBarrios)])->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Ana María Pérez')->sole()->only(['puesto_texto', 'barrio_id', 'barrio_texto']))
            ->toBe(['puesto_texto' => 'Escuela Rural', 'barrio_id' => null, 'barrio_texto' => 'Vereda La Cumbre']);
    });

    it('el soporte crea líderes con las mismas reglas: no se salta la autorización ni la cédula única (RN-20)', function () {
        $soporte = Usuario::factory()->soporte()->create();
        Usuario::factory()->lider()->create(['cedula' => '1122334']);

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana María Pérez', ...fichaNueva(['autorizacion_datos' => false])], $soporte)
            ->assertSessionHasErrors('autorizacion_datos');
        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana María Pérez', ...fichaNueva(['cedula' => '1122334'])], $soporte)
            ->assertSessionHasErrors('cedula');
        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana María Pérez', ...fichaNueva()], $soporte)->assertSessionHasNoErrors();
    });

    it('sin AUTORIZACION_DATOS la casilla no se exige', function () {
        config(['campana.autorizacion_datos' => false]);

        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana María Pérez', ...fichaNueva(['autorizacion_datos' => false])])->assertSessionHasNoErrors();
    });

    it('al administrador y al candidato no se les pide ficha y no se les guarda', function (string $rol) {
        crearUsuario(['rol' => $rol, 'nombre' => 'Otra Persona'])->assertSessionHasNoErrors();
        crearUsuario(['rol' => $rol, 'nombre' => 'Con Datos', ...fichaNueva(['cedula' => '5566778'])])->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Con Datos')->sole()->only(['cedula', 'municipio_id', 'mesa', 'barrio_id']))
            ->toBe(['cedula' => null, 'municipio_id' => null, 'mesa' => null, 'barrio_id' => null]);
    })->with(['admin', 'candidato']);

    it('sin un dato de la ficha tampoco se crea un almacenista', function () {
        crearUsuario(['rol' => 'almacenista', 'nombre' => 'Ana María Pérez', ...fichaNueva(['cedula' => ''])])->assertSessionHasErrors('cedula');

        expect(Usuario::query()->where('nombre', 'Ana María Pérez')->exists())->toBeFalse();
    });

    it('solo el administrador crea usuarios (403)', function (string $rol) {
        crearUsuario(['rol' => 'lider', 'nombre' => 'Ana Pérez'], Usuario::factory()->{$rol}()->create())->assertForbidden();

        expect(Usuario::query()->where('nombre', 'Ana Pérez')->exists())->toBeFalse();
    })->with(['coordinador', 'lider', 'encuestador', 'almacenista']);
});
