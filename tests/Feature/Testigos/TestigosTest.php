<?php

declare(strict_types=1);

use App\Models\Puesto;
use App\Models\ReporteMesa;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  array<string, mixed>  $e
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosTestigo(array $e, array $cambios = []): array
{
    return [
        'nombre_completo' => 'Pedro Pablo Rincón',
        'cedula' => '80.123.456',
        'telefono' => '300 111 2233',
        'correo' => ' Pedro@Correo.CO ',
        'puesto_id' => $e['puesto']->id,
        'mesas' => '1, 2 3',
        'responsabilidad_id' => $e['responsabilidad']->id,
        'observaciones' => '  Llega a las 7  ',
        ...$cambios,
    ];
}

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function crearTestigo(Usuario $como, array $datos): TestResponse
{
    return ingresarComo($como)->from(route('testigos.index'))->post(route('testigos.store'), $datos);
}

describe('RF-TES-01 y RF-TES-04 Crear y editar', function () {
    it('si otra alta con la misma cédula entra en ese instante, responde con el error en la cédula', function () {
        $e = escenarioTestigos();
        $otro = testigoDe($e, $e['c1'], ['cedula' => '111222333']);
        Testigo::creating(function () use ($otro): void {
            // Simula otra alta simultánea que se queda con la cédula: el insert choca con el índice único.
            DB::table('testigos')->where('id', $otro->id)->update(['cedula' => '80123456']);
        });

        crearTestigo($e['c1'], datosTestigo($e))->assertSessionHasErrors('cedula');
        Testigo::flushEventListeners();

        // No se creó otro testigo (el cambio simulado también se deshace con la transacción de la prueba).
        expect(Testigo::query()->count())->toBe(1);
    });

    it('un coordinador registra un testigo con mesas válidas, sin avisos, normalizado y auditado', function () {
        $e = escenarioTestigos();

        $respuesta = crearTestigo($e['c1'], datosTestigo($e))->assertRedirect(route('testigos.index'))->assertSessionHasNoErrors();

        $testigo = Testigo::query()->sole();
        expect($testigo->only(['nombre_completo', 'cedula', 'telefono', 'correo', 'mesas', 'observaciones', 'registrado_por', 'activo']))->toBe([
            'nombre_completo' => 'Pedro Pablo Rincón', 'cedula' => '80123456', 'telefono' => '3001112233', 'correo' => 'pedro@correo.co',
            'mesas' => [1, 2, 3], 'observaciones' => 'Llega a las 7', 'registrado_por' => $e['c1']->id, 'activo' => true,
        ])->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Testigo guardado'])
            ->and(detallesDeAuditoria('testigo_registrado'))->toBe(["testigo #{$testigo->id}, cédula 80123456"]);
    });

    it('avisa, sin bloquear, cuando una mesa ya está asignada a otro testigo activo del puesto', function () {
        $e = escenarioTestigos();
        testigoDe($e, $e['c2'], ['nombre_completo' => 'Ana Ruiz', 'mesas' => [2, 3, 4]]);
        testigoDe($e, $e['c2'], ['nombre_completo' => 'Retirado', 'mesas' => [1], 'activo' => false]);

        $respuesta = crearTestigo($e['c1'], datosTestigo($e))->assertSessionHasNoErrors();

        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'aviso', 'mensaje' => 'Guardado. Atención: Mesa(s) 2, 3 también asignada(s) a Ana Ruiz.'])
            ->and(Testigo::query()->count())->toBe(3);
    });

    it('rechaza una mesa fuera del rango del puesto y las mesas mal escritas', function (mixed $mesas) {
        $e = escenarioTestigos();

        crearTestigo($e['c1'], datosTestigo($e, ['mesas' => $mesas]))->assertSessionHasErrors('mesas');
    })->with(['mayor que las del puesto' => ['7'], 'texto' => ['uno'], 'rango al revés' => ['5-2'], 'no texto' => [['1']]]);

    it('una cédula de testigo repetida se rechaza', function () {
        $e = escenarioTestigos();
        testigoDe($e, $e['c2'], ['cedula' => '80123456']);

        crearTestigo($e['c1'], datosTestigo($e))->assertSessionHasErrors('cedula');
    });

    it('valida los demás campos', function (array $cambios, string $campo, ?string $mensaje = null) {
        $e = escenarioTestigos();
        $cambios = array_map(fn (mixed $valor): mixed => $valor instanceof Closure ? $valor() : $valor, $cambios);

        $respuesta = crearTestigo($e['c1'], datosTestigo($e, $cambios))->assertSessionHasErrors($campo);
        if ($mensaje !== null) {
            $respuesta->assertSessionHasErrors([$campo => $mensaje]);
        }
    })->with([
        'nombre corto' => [['nombre_completo' => 'Ana'], 'nombre_completo'],
        'sin teléfono' => [['telefono' => ''], 'telefono'],
        'correo no válido' => [['correo' => 'no-es-correo'], 'correo', 'El correo no es válido.'],
        'puesto inactivo' => [['puesto_id' => fn () => Puesto::factory()->inactivo()->create()->id], 'puesto_id', 'El puesto de votación no es válido.'],
        'sin responsabilidad' => [['responsabilidad_id' => null], 'responsabilidad_id', 'La responsabilidad no es válida.'],
        'observaciones largas' => [['observaciones' => str_repeat('a', 301)], 'observaciones'],
    ]);

    it('sin mesas se guarda nulo', function () {
        $e = escenarioTestigos();

        crearTestigo($e['admin'], datosTestigo($e, ['mesas' => '']))->assertSessionHasNoErrors();

        expect(Testigo::query()->sole()->mesas)->toBeNull();
    });

    it('editar conserva el puesto y la responsabilidad actuales aunque estén inactivos, y lo audita', function () {
        $e = escenarioTestigos();
        $testigo = testigoDe($e, $e['c1'], ['cedula' => '80123456']);
        $e['puesto']->update(['activo' => false]);

        $respuesta = ingresarComo($e['c1'])->from(route('testigos.index'))->put(route('testigos.update', $testigo), datosTestigo($e, ['mesas' => '4']))
            ->assertSessionHasNoErrors();

        expect($testigo->refresh()->mesas)->toBe([4])
            ->and($testigo->actualizado_por)->toBe($e['c1']->id)
            ->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Testigo guardado'])
            ->and(detallesDeAuditoria('testigo_editado'))->toBe(["testigo #{$testigo->id}, cédula 80123456"]);
    });
});

describe('RN-04 Alcance', function () {
    it('un coordinador ve solo los testigos que registró y el administrador todos', function () {
        $e = escenarioTestigos();
        $deC1 = testigoDe($e, $e['c1'], ['nombre_completo' => 'De Carla']);
        testigoDe($e, $e['c2'], ['nombre_completo' => 'De Ciro']);
        $nombres = function (Usuario $como): array {
            $filas = [];
            ingresarComo($como)->get(route('testigos.index'))->assertOk()->assertInertia(function (Assert $p) use (&$filas) {
                $filas = array_column($p->toArray()['props']['filas'], 'nombre_completo');
            });

            return $filas;
        };

        expect($nombres($e['c1']))->toBe(['De Carla'])
            ->and($nombres($e['admin']))->toHaveCount(2);

        ingresarComo($e['c2'])->from(route('testigos.index'))->put(route('testigos.update', $deC1), datosTestigo($e))->assertNotFound();
    });

    it('un líder no accede a testigos (403)', function () {
        $e = escenarioTestigos();

        ingresarComo(Usuario::factory()->lider()->create())->get(route('testigos.index'))->assertForbidden();
        crearTestigo(Usuario::factory()->lider()->create(), datosTestigo($e))->assertForbidden();
    });
});

describe('RF-TES-03 Listar', function () {
    it('trae los datos de cada fila; "registrado por" solo para el admin', function () {
        $e = escenarioTestigos();
        $testigo = testigoDe($e, $e['c1'], ['nombre_completo' => 'Pedro Pablo', 'mesas' => [1, 2, 5]]);
        ReporteMesa::factory()->create(['testigo_id' => $testigo->id, 'puesto_id' => $e['puesto']->id, 'mesa' => 1]);

        $fila = fn (Usuario $como) => ingresarComo($como)->get(route('testigos.index'))->assertOk()->viewData('page')['props']['filas'][0];

        expect($fila($e['admin']))->toMatchArray([
            'id' => $testigo->id, 'nombre_completo' => 'Pedro Pablo', 'mesas' => [1, 2, 5], 'mesas_texto' => '1, 2, 5',
            'puesto' => 'Colegio Central', 'municipio' => 'San Martín (Meta)', 'responsabilidad' => 'Testigo de mesa',
            'registrado_por' => ['codigo' => 'C-001', 'nombre' => 'Carla Gómez'], 'acceso' => null, 'reportes' => 1, 'activo' => true,
        ])->and($fila($e['c1']))->not->toHaveKey('registrado_por');
    });

    it('filtra por texto, puesto, responsabilidad, estado y sin mesa; ordena por puesto, primera mesa y nombre', function () {
        $e = escenarioTestigos();
        $otro = Puesto::factory()->create(['nombre' => 'Aula Norte', 'municipio_id' => sanMartin()->id]);
        testigoDe($e, $e['admin'], ['nombre_completo' => 'Beto Mesa Tres', 'mesas' => [3]]);
        testigoDe($e, $e['admin'], ['nombre_completo' => 'Ana Mesa Uno', 'mesas' => [1, 9]]);
        testigoDe($e, $e['admin'], ['nombre_completo' => 'Sin Mesa', 'mesas' => null, 'telefono' => '3109998877']);
        testigoDe($e, $e['admin'], ['nombre_completo' => 'Retirada', 'activo' => false]);
        testigoDe($e, $e['admin'], ['nombre_completo' => 'Del Aula', 'puesto_id' => $otro->id, 'mesas' => [8]]);
        $nombres = function (array $filtros = []) use ($e): array {
            return array_column(ingresarComo($e['admin'])->get(route('testigos.index', $filtros))->viewData('page')['props']['filas'], 'nombre_completo');
        };

        expect($nombres())->toBe(['Del Aula', 'Ana Mesa Uno', 'Beto Mesa Tres', 'Sin Mesa'])
            ->and($nombres(['q' => '310999']))->toBe(['Sin Mesa'])
            ->and($nombres(['puesto' => $otro->id]))->toBe(['Del Aula'])
            ->and($nombres(['estado' => 'inactivos']))->toBe(['Retirada'])
            ->and($nombres(['estado' => 'todos']))->toHaveCount(5)
            ->and($nombres(['sin_mesa' => 1]))->toBe(['Sin Mesa']);
    });
});

describe('RF-TES-05 Retirar y reactivar', function () {
    it('retirar desactiva su usuario y cierra sus sesiones; reactivar lo activa', function () {
        $e = escenarioTestigos();
        $usuario = Usuario::factory()->testigo()->create();
        $testigo = testigoDe($e, $e['c1'], ['usuario_id' => $usuario->id]);
        $sesion = sesionEnBase($usuario, 1);

        $respuesta = ingresarComo($e['c1'])->from(route('testigos.index'))->post(route('testigos.estado', $testigo), ['activo' => false]);

        expect($testigo->refresh()->activo)->toBeFalse()
            ->and($usuario->refresh()->activo)->toBeFalse()
            ->and(DB::table('sessions')->where('id', $sesion)->exists())->toBeFalse()
            ->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Testigo retirado'])
            ->and(detallesDeAuditoria('testigo_retirado'))->toBe(["testigo #{$testigo->id}, cédula {$testigo->cedula}"]);

        // Un doble clic en "Retirar" no lo vuelve a activar.
        ingresarComo($e['c1'])->from(route('testigos.index'))->post(route('testigos.estado', $testigo), ['activo' => false]);
        expect($testigo->refresh()->activo)->toBeFalse()->and(detallesDeAuditoria('testigo_retirado'))->toHaveCount(1);

        $respuesta = ingresarComo($e['c1'])->from(route('testigos.index'))->post(route('testigos.estado', $testigo), ['activo' => true]);

        expect($testigo->refresh()->activo)->toBeTrue()->and($usuario->refresh()->activo)->toBeTrue()
            ->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Testigo reactivado'])
            ->and(detallesDeAuditoria('testigo_activado'))->toHaveCount(1);
    });
});

describe('RF-TES-07 Eliminar (admin)', function () {
    it('el admin elimina un testigo sin reportes; su usuario queda inactivo y sin sesiones', function () {
        $e = escenarioTestigos();
        $usuario = Usuario::factory()->testigo()->create();
        $testigo = testigoDe($e, $e['c1'], ['usuario_id' => $usuario->id]);
        sesionEnBase($usuario, 1);

        $respuesta = ingresarComo($e['admin'])->from(route('testigos.index'))->delete(route('testigos.destroy', $testigo));

        expect(Testigo::query()->count())->toBe(0)
            ->and($usuario->refresh()->activo)->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $usuario->id)->exists())->toBeFalse()
            ->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Testigo eliminado'])
            ->and(detallesDeAuditoria('testigo_eliminado'))->toBe(["testigo #{$testigo->id}, cédula {$testigo->cedula}"]);
    });

    it('un testigo con reportes no se elimina: se retira', function () {
        $e = escenarioTestigos();
        $testigo = testigoDe($e, $e['c1']);
        ReporteMesa::factory()->create(['testigo_id' => $testigo->id, 'puesto_id' => $e['puesto']->id, 'mesa' => 1]);

        ingresarComo($e['admin'])->from(route('testigos.index'))->delete(route('testigos.destroy', $testigo))
            ->assertSessionHasErrors(['testigo' => 'Este testigo ya envió reportes: no se puede eliminar. Retírelo.']);

        expect(Testigo::query()->count())->toBe(1);
    });

    it('el coordinador no elimina (403)', function () {
        $e = escenarioTestigos();

        ingresarComo($e['c1'])->delete(route('testigos.destroy', testigoDe($e, $e['c1'])))->assertForbidden();
    });
});
