<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** @return TestResponse<Response> */
function cargarUsuarios(string $lineas, ?Usuario $como = null): TestResponse
{
    $como ??= Usuario::query()->where('codigo', 'A-001')->first() ?? Usuario::factory()->admin()->create(['codigo' => 'A-001']);

    return ingresarComo($como)
        ->from(route('usuarios.index'))
        ->post(route('usuarios.importar'), ['lineas' => $lineas]);
}

/**
 * Errores de la carga (el general y los de cada línea), en orden.
 *
 * @param  TestResponse<Response>  $respuesta
 * @return array<string, string>
 */
function erroresDeCarga(TestResponse $respuesta): array
{
    $respuesta->assertRedirect(route('usuarios.index'));
    // Con la sesión serializada en JSON (config/session.php) la bolsa de errores queda como arreglo.
    $bolsa = app('session.store')->get('errors');
    $errores = match (true) {
        $bolsa instanceof ViewErrorBag => $bolsa->getBag('default')->toArray(),
        is_array($bolsa) => $bolsa['default']['messages'] ?? [],
        default => [],
    };

    return array_map(fn (array $mensajes): string => (string) $mensajes[0], $errores);
}

/** Error de una carga de una sola línea. */
function errorDeLinea(string $linea): string
{
    return erroresDeCarga(cargarUsuarios($linea))['lineas.1'] ?? '';
}

/**
 * Credenciales que devolvió la carga.
 *
 * @param  TestResponse<Response>  $respuesta
 * @return list<array<string, string>>
 */
function credencialesCargadas(TestResponse $respuesta): array
{
    $respuesta->assertSessionHasNoErrors();
    $creados = flashInertia($respuesta, 'creados');

    return is_array($creados) ? array_values($creados) : [];
}

describe('RF-USU-04 Carga masiva', function () {
    it('crea los usuarios indicados con clave temporal y devuelve sus credenciales una sola vez', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        $carla = Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);

        $creados = credencialesCargadas(cargarUsuarios(implode("\n", [
            'Código;Nombre;Teléfono;Coordinador;Rol',
            ';  Ana   Pérez ;+57 300 123 4567;c-001',
            '',
            "l-020\tBeto Ruiz\t\t\tLÍDER",
            ',Darío Mora,,C-001,coordinador',
        ]), $admin));
        $usuarios = Usuario::query()->whereKeyNot([$admin->id, $carla->id])->orderBy('id')->get();

        expect($usuarios->map(fn (Usuario $u) => [$u->codigo, $u->usuario, $u->nombre, $u->telefono, $u->rol, $u->coordinador_id])->all())->toBe([
            ['L-001', 'L-001', 'Ana Pérez', '3001234567', Rol::Lider, $carla->id],
            ['L-020', 'L-020', 'Beto Ruiz', null, Rol::Lider, null],
            ['C-002', 'C-002', 'Darío Mora', null, Rol::Coordinador, null],
        ])
            ->and($usuarios->every(fn (Usuario $u) => $u->activo && $u->cambiar_clave))->toBeTrue()
            ->and(array_map(fn (array $c) => array_diff_key($c, ['clave' => 1]), $creados))->toBe([
                ['codigo' => 'L-001', 'nombre' => 'Ana Pérez', 'rol' => 'Líder', 'usuario' => 'L-001'],
                ['codigo' => 'L-020', 'nombre' => 'Beto Ruiz', 'rol' => 'Líder', 'usuario' => 'L-020'],
                ['codigo' => 'C-002', 'nombre' => 'Darío Mora', 'rol' => 'Coordinador', 'usuario' => 'C-002'],
            ])
            ->and(Hash::check($creados[1]['clave'], $usuarios[1]->password))->toBeTrue()
            ->and(detallesDeAuditoria('usuarios_importados'))->toBe(['3 usuarios'])
            ->and(detallesDeAuditoria('usuario_creado'))->toBe([]);
    });

    it('con una tabulación al principio toma el código vacío (fila de Excel sin código)', function () {
        cargarUsuarios("\tAna Pérez\t3001234567")->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Ana Pérez')->value('codigo'))->toBe('L-001');
    });

    it('si una línea tiene error no crea a nadie e indica la línea (todo o nada)', function () {
        Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);

        $errores = erroresDeCarga(cargarUsuarios("Ana Pérez\n;Ana Pérez;;C-001\n\n;Beto Ruiz;;C-009"));

        expect($errores)->toBe([
            'lineas' => 'No se creó ningún usuario. Corrija estas líneas:',
            'lineas.1' => 'Línea 1: el código ANA PÉREZ no es válido',
            'lineas.4' => 'Línea 4: no existe el coordinador C-009',
        ])
            ->and(Usuario::query()->where('rol', 'lider')->exists())->toBeFalse()
            ->and(detallesDeAuditoria('usuarios_importados'))->toBe([]);
    });

    it('rechaza a quien no es administrador (403)', function (string $rol) {
        cargarUsuarios(';Ana Pérez', Usuario::factory()->{$rol}()->create())->assertForbidden();

        expect(Usuario::query()->where('nombre', 'Ana Pérez')->exists())->toBeFalse();
    })->with(['coordinador', 'lider']);
});

describe('RF-USU-04 Validación de cada línea', function () {
    it('valida en orden rol, código, nombre, teléfono y coordinador, y da solo el primer error', function (string $linea, string $motivo) {
        Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);
        Usuario::factory()->coordinador()->inactivo()->create(['codigo' => 'C-002']);
        Usuario::factory()->lider()->create(['codigo' => 'ZONA-1', 'usuario' => 'L-077']);

        expect(errorDeLinea($linea))->toBe("Línea 1: {$motivo}");
    })->with([
        'rol desconocido' => ['L 1;A;abc;C-404;jefe', 'el rol debe ser "lider" o "coordinador"'],
        'encuestador' => [';Ana Pérez;;;encuestador', 'el rol debe ser "lider" o "coordinador"'],
        'admin' => [';Ana Pérez;;;admin', 'el rol debe ser "lider" o "coordinador"'],
        'formato del código' => ['L 1;A;abc;C-404', 'el código L 1 no es válido'],
        'código existente' => ['zona-1;A;abc', 'el código ZONA-1 ya existe'],
        'código igual a un usuario' => ['l-077;Ana Pérez', 'el código L-077 ya existe'],
        'falta el nombre' => ['L-001;;abc', 'falta el nombre'],
        'nombre corto' => ['L-001;An;abc', 'el nombre debe tener entre 3 y 100 caracteres'],
        'nombre largo' => ['L-001;'.str_repeat('a', 101), 'el nombre debe tener entre 3 y 100 caracteres'],
        'teléfono' => ['L-001;Ana Pérez;123456;C-404', 'el teléfono debe tener entre 7 y 10 dígitos'],
        'coordinador inexistente' => [';Ana Pérez;;c-404', 'no existe el coordinador C-404'],
        'coordinador inactivo' => [';Ana Pérez;;C-002', 'no existe el coordinador C-002'],
        'coordinador que no es coordinador' => [';Ana Pérez;;ZONA-1', 'no existe el coordinador ZONA-1'],
    ]);

    it('acepta el rol vacío, líder con tilde y coordinador sin distinguir mayúsculas', function () {
        cargarUsuarios(";Ana Pérez\n;Beto Ruiz;;;Líder\n;Carla Gómez;;;COORDINADOR")->assertSessionHasNoErrors();

        expect(Usuario::query()->whereNot('codigo', 'A-001')->orderBy('id')->pluck('rol')->all())
            ->toBe([Rol::Lider, Rol::Lider, Rol::Coordinador]);
    });

    it('para un coordinador ignora la columna del coordinador', function () {
        cargarUsuarios(';Carla Gómez;;C-404;coordinador')->assertSessionHasNoErrors();

        expect(Usuario::query()->where('codigo', 'C-001')->sole()->coordinador_id)->toBeNull();
    });

    it('un coordinador creado en la misma carga no sirve como coordinador', function () {
        expect(erroresDeCarga(cargarUsuarios("C-050;Carla Gómez;;;coordinador\n;Ana Pérez;;C-050"))['lineas.2'] ?? '')
            ->toBe('Línea 2: no existe el coordinador C-050');
    });
});

describe('RF-USU-04 Códigos dentro de la carga', function () {
    it('los códigos automáticos cuentan los existentes y los de líneas válidas anteriores', function () {
        Usuario::factory()->lider()->create(['codigo' => 'ZONA-1', 'usuario' => 'L-004']);

        cargarUsuarios(";Ana Pérez\nL-010;Beto Ruiz\n;Carla Gómez\n;Darío Mora;;;coordinador")->assertSessionHasNoErrors();

        expect(Usuario::query()->whereNot('codigo', 'A-001')->orderBy('id')->pluck('codigo')->all())
            ->toBe(['ZONA-1', 'L-005', 'L-010', 'L-011', 'C-001']);
    });

    it('un código repetido en la carga es un error en la línea posterior', function () {
        $errores = erroresDeCarga(cargarUsuarios("L-001;Ana Pérez\nl-001;Beto Ruiz\n;Carla Gómez\nL-002;Darío Mora"));

        expect(array_diff_key($errores, ['lineas' => 1]))->toBe([
            'lineas.2' => 'Línea 2: el código L-001 ya existe',
            'lineas.4' => 'Línea 4: el código L-002 ya existe',
        ]);
    });

    it('una línea con error no ocupa su código', function () {
        $errores = erroresDeCarga(cargarUsuarios("L-001;An\n;Be\nL-001;Ana Pérez\n;Beto Ruiz\nC-001;X"));

        expect(array_keys($errores))->toBe(['lineas', 'lineas.1', 'lineas.2', 'lineas.5']);
    });
});

describe('RF-USU-04 Límites', function () {
    it('exige al menos una línea sin contar el encabezado', function (string $lineas) {
        expect(erroresDeCarga(cargarUsuarios($lineas)))->toBe(['lineas' => 'Pegue al menos una línea.']);
    })->with([
        'vacío' => [''],
        'solo líneas en blanco' => ["  \n\t\n"],
        'solo el encabezado' => ["Código;Nombre\n\n"],
    ]);

    it('admite 1000 líneas con contenido, incluido el encabezado, y rechaza la 1001', function () {
        $encabezado = 'Código;Nombre';
        $lineaConError = ';Ana Pérez;;;jefe';

        $mil = erroresDeCarga(cargarUsuarios($encabezado."\n".str_repeat($lineaConError."\n\n", 999)));
        $milUna = erroresDeCarga(cargarUsuarios($encabezado."\n".str_repeat($lineaConError."\n", 1000)));

        expect($mil['lineas'] ?? '')->toBe('No se creó ningún usuario. Corrija estas líneas:')
            ->and($mil)->toHaveKey('lineas.1998')
            ->and($milUna)->toBe(['lineas' => 'Máximo 1000 líneas por carga.']);
    });
});

describe('RF-USU-04 Guardado', function () {
    it('cifra las claves temporales con Argon2id al mínimo de OWASP (ADR-09)', function () {
        config(['hashing.argon.memory' => 65536, 'hashing.argon.time' => 4]);
        app('hash')->forgetDrivers();

        $creados = credencialesCargadas(cargarUsuarios(';Ana Pérez'));
        $usuario = Usuario::query()->where('codigo', 'L-001')->sole();

        expect(Hash::info($usuario->password))->toMatchArray(['algoName' => 'argon2id'])
            ->and(Hash::info($usuario->password)['options'])->toMatchArray(['memory_cost' => 19456, 'time_cost' => 2])
            ->and(Hash::check($creados[0]['clave'], $usuario->password))->toBeTrue();
    });

    it('si un código automático choca con el índice único, reintenta la carga completa', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        $intentos = 0;
        Usuario::creating(function (Usuario $usuario) use (&$intentos): void {
            if ($usuario->nombre === 'Beto Ruiz' && $intentos++ === 0) {
                // Simula otra alta simultánea con el mismo código: el insert choca y se revierte todo el lote.
                DB::table('usuarios')->insert(['codigo' => 'L-002', 'usuario' => 'x-carrera', 'nombre' => 'Carrera', 'password' => 'x', 'rol' => 'lider']);
            }
        });

        cargarUsuarios(";Ana Pérez\n;Beto Ruiz", $admin)->assertSessionHasNoErrors();
        Usuario::flushEventListeners();

        expect($intentos)->toBe(2)
            ->and(Usuario::query()->where('rol', 'lider')->orderBy('id')->pluck('codigo')->all())->toBe(['L-001', 'L-002']);
    });

    it('si el choque se repite, no crea a nadie y pide intentar de nuevo', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        Usuario::creating(function (Usuario $usuario): void {
            DB::table('usuarios')->insert(['codigo' => $usuario->codigo, 'usuario' => 'x-'.$usuario->codigo, 'nombre' => 'Carrera', 'password' => 'x', 'rol' => 'lider']);
        });

        $errores = erroresDeCarga(cargarUsuarios(';Ana Pérez', $admin));
        Usuario::flushEventListeners();

        expect($errores)->toBe(['lineas' => 'Otro usuario tomó uno de estos códigos mientras se guardaban. Intente de nuevo.'])
            ->and(Usuario::query()->where('rol', 'lider')->exists())->toBeFalse();
    });
});
