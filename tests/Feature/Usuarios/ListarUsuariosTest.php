<?php

declare(strict_types=1);

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Barrio;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * Códigos de las filas del listado, en orden.
 *
 * @param  TestResponse<Response>  $respuesta
 * @return list<string>
 */
function codigosListados(TestResponse $respuesta): array
{
    return array_column($respuesta->assertOk()->inertiaProps('filas'), 'codigo');
}

/**
 * Filas del listado indexadas por $campo.
 *
 * @return array<int|string, array<string, mixed>>
 */
function filasPor(Usuario $quien, string $campo): array
{
    return array_column(listarComo($quien)->assertOk()->inertiaProps('filas'), null, $campo);
}

/**
 * Escenario de los filtros: [admin, coordinadora C-001].
 *
 * @return array{Usuario, Usuario}
 */
function escenarioFiltros(): array
{
    $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001', 'nombre' => 'Administrador']);
    $carla = Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Gómez']);
    Usuario::factory()->lider($carla)->create(['codigo' => 'L-001', 'nombre' => 'Ana Pérez']);
    Usuario::factory()->lider()->inactivo()->create(['codigo' => 'L-002', 'nombre' => 'Beto 100% Ruiz']);
    Usuario::factory()->encuestador()->create(['codigo' => 'E-001', 'nombre' => 'Eva Sáenz', 'usuario' => 'eva_s']);

    return [$admin, $carla];
}

/**
 * @param  array<string, string>  $filtros
 * @return TestResponse<Response>
 */
function listarComo(Usuario $usuario, array $filtros = []): TestResponse
{
    return ingresarComo($usuario)->get(route('usuarios.index', $filtros));
}

describe('RF-USU-02 Alcance del listado', function () {
    it('el admin ve a todos menos los testigos, por rol y luego por código', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        Usuario::factory()->encuestador()->create(['codigo' => 'E-001']);
        Usuario::factory()->lider()->create(['codigo' => 'l-002']);
        Usuario::factory()->lider()->create(['codigo' => 'L-001']);
        Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);
        Usuario::factory()->testigo()->create(['codigo' => 'T-001']);

        expect(codigosListados(listarComo($admin)))->toBe(['A-001', 'C-001', 'L-001', 'L-002', 'E-001']);
    });

    it('el coordinador ve solo a sus líderes ("Mis líderes")', function () {
        $coordinador = Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);
        $otro = Usuario::factory()->coordinador()->create(['codigo' => 'C-002']);
        Usuario::factory()->lider($coordinador)->create(['codigo' => 'L-002']);
        Usuario::factory()->lider($coordinador)->inactivo()->create(['codigo' => 'L-001']);
        Usuario::factory()->lider($otro)->create(['codigo' => 'L-003']);
        Usuario::factory()->lider()->create(['codigo' => 'L-004']);
        Usuario::factory()->encuestador()->create();
        Usuario::factory()->testigo()->create();
        Usuario::factory()->admin()->create();

        listarComo($coordinador)->assertInertia(fn (Assert $p) => $p->component('Usuarios/Index'));
        expect(codigosListados(listarComo($coordinador)))->toBe(['L-001', 'L-002']);
    });

    it('rechaza a los roles sin la capacidad supervisar (403)', function (string $rol) {
        listarComo(Usuario::factory()->{$rol}()->create())->assertForbidden();
    })->with(['lider', 'testigo', 'encuestador']);

    it('el admin recibe los siguientes códigos por rol y los coordinadores', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        $c1 = Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Gómez']);
        $c2 = Usuario::factory()->coordinador()->inactivo()->create(['codigo' => 'C-004', 'nombre' => 'Darío Mora']);
        Usuario::factory()->lider()->create(['codigo' => 'L-007']);
        Usuario::factory()->testigo()->create(['codigo' => 'T-003']);

        listarComo($admin)->assertInertia(fn (Assert $p) => $p
            ->where('siguiente', ['lider' => 'L-008', 'coordinador' => 'C-005', 'encuestador' => 'E-001', 'almacenista' => 'ALM-001', 'coordinador_agenda' => 'AG-001', 'candidato' => 'CAN-001', 'admin' => 'A-002'])
            ->where('coordinadores', [
                ['id' => $c1->id, 'codigo' => 'C-001', 'nombre' => 'Carla Gómez', 'activo' => true],
                ['id' => $c2->id, 'codigo' => 'C-004', 'nombre' => 'Darío Mora', 'activo' => false],
            ]));
    });

    it('el coordinador no recibe siguientes códigos ni coordinadores', function () {
        listarComo(Usuario::factory()->coordinador()->create())->assertInertia(fn (Assert $p) => $p
            ->where('siguiente', null)
            ->where('coordinadores', []));
    });
});

describe('RF-USU-02 Filtros (admin)', function () {
    it('filtra por texto en código, nombre o usuario, sin distinguir mayúsculas', function (string $q, array $esperado) {
        [$admin] = escenarioFiltros();

        expect(codigosListados(listarComo($admin, ['q' => $q])))->toBe($esperado);
    })->with([
        'código' => ['c-00', ['C-001']],
        'nombre' => ['pérez', ['L-001']],
        'usuario' => ['EVA_', ['E-001']],
    ]);

    it('trata % y _ como texto literal', function () {
        [$admin] = escenarioFiltros();

        expect(codigosListados(listarComo($admin, ['q' => '100%'])))->toBe(['L-002'])
            ->and(codigosListados(listarComo($admin, ['q' => '%'])))->toBe(['L-002'])
            ->and(codigosListados(listarComo($admin, ['q' => '_'])))->toBe(['E-001']);
    });

    it('filtra por rol', function () {
        [$admin] = escenarioFiltros();

        expect(codigosListados(listarComo($admin, ['rol' => 'lider'])))->toBe(['L-001', 'L-002'])
            ->and(codigosListados(listarComo($admin, ['rol' => 'encuestador'])))->toBe(['E-001']);
    });

    it('filtra por coordinador y por líderes sin coordinador', function () {
        [$admin, $carla] = escenarioFiltros();

        expect(codigosListados(listarComo($admin, ['coordinador' => (string) $carla->id])))->toBe(['L-001'])
            ->and(codigosListados(listarComo($admin, ['coordinador' => 'ninguno'])))->toBe(['L-002']);
    });

    it('filtra por activos', function () {
        [$admin] = escenarioFiltros();

        expect(codigosListados(listarComo($admin, ['activo' => '1'])))->toBe(['A-001', 'C-001', 'L-001', 'E-001']);
    });

    it('ignora los valores de filtro no válidos', function () {
        [$admin] = escenarioFiltros();

        expect(codigosListados(listarComo($admin, ['rol' => 'testigo', 'coordinador' => 'x', 'activo' => 'si'])))
            ->toBe(['A-001', 'C-001', 'L-001', 'L-002', 'E-001']);
    });

    it('devuelve los filtros aplicados', function () {
        [$admin] = escenarioFiltros();

        listarComo($admin, ['q' => ' ana ', 'rol' => 'lider'])->assertInertia(fn (Assert $p) => $p
            ->where('filtros', ['q' => 'ana', 'rol' => 'lider', 'coordinador' => null, 'activo' => false, 'pendientes' => false]));
    });

    it('filtra al equipo con la ficha pendiente (el encuestador también lleva ficha desde 2026-10-21)', function () {
        [$admin, $carla] = escenarioFiltros();
        $completa = ['cedula' => '1234567', 'telefono' => '3001234567', 'municipio_id' => sanMartin()->id, 'mesa' => '3', 'barrio_texto' => 'Centro'];
        Usuario::query()->where('codigo', 'L-001')->firstOrFail()->forceFill($completa)->save();
        $carla->forceFill([...$completa, 'cedula' => '7654321', 'barrio_texto' => null, 'barrio_id' => Barrio::factory()->create()->id])->save();

        expect(codigosListados(listarComo($admin, ['pendientes' => '1'])))->toBe(['L-002', 'E-001']);
    });

    it('el coordinador no puede usar filtros', function () {
        [$admin, $carla] = escenarioFiltros();

        $lider = Usuario::factory()->lider($carla)->create(['codigo' => 'L-009']);

        expect(codigosListados(listarComo($carla, ['q' => 'zzz', 'rol' => 'encuestador'])))->toBe(['L-001', $lider->codigo]);
    });
});

describe('RF-USU-02 Columnas', function () {
    it('envía los datos de cada fila con las columnas calculadas', function () {
        $admin = Usuario::factory()->admin()->create();
        $coordinador = Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Gómez']);
        $lider = Usuario::factory()->lider($coordinador)->create([
            'codigo' => 'L-001', 'nombre' => 'Ana Pérez', 'usuario' => 'L-001', 'telefono' => '3001234567',
            'cambiar_clave' => true, 'ultimo_acceso' => '2026-10-15 13:30:00+00', 'cedula' => '1234', 'foto' => 'fichas/1.jpg',
        ]);
        Usuario::factory()->lider($coordinador)->inactivo()->create();
        Referido::factory()->de($lider)->count(2)->create();
        Referido::factory()->de($lider)->descartado()->create();

        $filas = filasPor($admin, 'codigo');

        expect($filas['L-001'])->toBe([
            'id' => $lider->id,
            'codigo' => 'L-001',
            'nombre' => 'Ana Pérez',
            'usuario' => 'L-001',
            'telefono' => '3001234567',
            'correo' => null,
            'rol' => 'lider',
            'rol_etiqueta' => 'Líder',
            'activo' => true,
            'coordinador' => ['codigo' => 'C-001', 'nombre' => 'Carla Gómez'],
            'ultimo_acceso' => '2026-10-15T13:30:00+00:00',
            'cambiar_clave' => true,
            'bloqueado' => false,
            'registros' => 2,
            'lideres' => 0,
            'tiene_ficha' => true,
            'ficha_pendiente' => true,
            'tiene_foto' => true,
            'puede' => ['editar' => true, 'restablecer' => true, 'cerrar_sesiones' => true, 'estado' => false, 'ficha' => true],
        ])
            ->and($filas['C-001']['lideres'])->toBe(2)
            ->and($filas['C-001']['coordinador'])->toBeNull()
            ->and($filas['C-001']['ultimo_acceso'])->toBeNull()
            ->and($filas['C-001']['tiene_ficha'])->toBeFalse()
            ->and($filas['C-001']['ficha_pendiente'])->toBeTrue();
    });

    it('la ficha está pendiente mientras le falte cédula, teléfono, municipio, mesa o barrio; el admin y el candidato no tienen ficha', function (array $falta, bool $pendiente) {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        Usuario::factory()->candidato()->create(['codigo' => 'E-001']);
        Usuario::factory()->lider()->create([
            'codigo' => 'L-001', 'cedula' => '1234567', 'telefono' => '3001234567', 'municipio_id' => sanMartin()->id, 'mesa' => '3',
            'barrio_id' => null, 'barrio_texto' => 'Vereda Alta', ...$falta,
        ]);

        $filas = filasPor($admin, 'codigo');

        expect($filas['L-001']['ficha_pendiente'])->toBe($pendiente)
            ->and($filas['A-001']['ficha_pendiente'])->toBeFalse()
            ->and($filas['E-001']['ficha_pendiente'])->toBeFalse();
    })->with([
        'completa (barrio escrito)' => [[], false],
        'sin cédula' => [['cedula' => null], true],
        'sin teléfono' => [['telefono' => null], true],
        'sin municipio' => [['municipio_id' => null], true],
        'sin mesa' => [['mesa' => null], true],
        'sin barrio' => [['barrio_texto' => null], true],
    ]);

    it('marca como bloqueada la cuenta que el limitador de ingreso bloqueó', function () {
        $admin = Usuario::factory()->admin()->create();
        $lider = Usuario::factory()->lider()->create(['usuario' => 'L-001']);
        RateLimiter::hit(LoginRequest::claveBloqueo('l-001'), 900);

        $filas = filasPor($admin, 'id');

        expect($filas[$lider->id]['bloqueado'])->toBeTrue()
            ->and($filas[$admin->id]['bloqueado'])->toBeFalse();
    });
});
