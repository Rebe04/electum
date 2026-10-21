<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\travelTo;

/** @return TestResponse<Response> */
function verFicha(Usuario $como, Usuario $de): TestResponse
{
    return ingresarComo($como)->get(route('usuarios.index', ['ficha' => $de->id]), [
        ...cabecerasInertia(),
        'X-Inertia-Partial-Component' => 'Usuarios/Index',
        'X-Inertia-Partial-Data' => 'ficha',
    ]);
}

/**
 * @param  array<string, mixed>  $e
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosFicha(array $e, array $cambios = []): array
{
    return [
        'nombre' => 'Ana María Pérez',
        'telefono' => '3001234567',
        'cedula' => '1.122.334',
        'municipio_id' => sanMartin()->id,
        'puesto_id' => $e['puesto']->id,
        'mesa' => '4',
        'barrio_id' => $e['barrio']->id,
        'autorizacion_datos' => true,
        ...$cambios,
    ];
}

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function guardarFicha(Usuario $como, Usuario $de, array $datos): TestResponse
{
    return ingresarComo($como)->from(route('usuarios.index'))->put(route('fichas.update', $de), $datos);
}

describe('RF-FIC-01 Alcance de fichas', function () {
    it('el administrador ve fichas de líderes y coordinadores; el coordinador, solo de sus líderes', function () {
        $e = escenarioFichas();

        verFicha($e['admin'], $e['l2'])->assertOk()->assertJsonPath('props.ficha.codigo', 'L-002');
        verFicha($e['admin'], $e['c1'])->assertOk()->assertJsonPath('props.ficha.codigo', 'C-001');
        verFicha($e['c1'], $e['l1'])->assertOk()->assertJsonPath('props.ficha.codigo', 'L-001');
    });

    it('el administrador ve y guarda la ficha del coordinador de agenda, el almacenista y el encuestador; el coordinador no (404)', function (string $rol) {
        $e = escenarioFichas();
        $persona = Usuario::factory()->{$rol}()->create();

        verFicha($e['admin'], $persona)->assertOk()->assertJsonPath('props.ficha.id', $persona->id);
        verFicha($e['c1'], $persona)->assertNotFound();
        guardarFicha($e['admin'], $persona, datosFicha($e, ['cedula' => '9.988.776']))->assertSessionHasNoErrors();
        expect($persona->fresh()?->cedula)->not->toBeNull()
            ->and($persona->fresh()?->tieneFichaPendiente())->toBeFalse();
    })->with(['coordinadorAgenda', 'almacenista', 'encuestador']);

    it('el administrador y el candidato no tienen ficha (404) ni quedan con ficha pendiente', function (string $rol) {
        $e = escenarioFichas();
        $persona = Usuario::factory()->{$rol}()->create();

        verFicha($e['admin'], $persona)->assertNotFound();
        expect($persona->tieneFichaPendiente())->toBeFalse();
    })->with(['admin', 'candidato']);

    it('un almacenista sin ficha queda con la ficha pendiente', function () {
        expect(Usuario::factory()->almacenista()->create()->tieneFichaPendiente())->toBeTrue();
    });

    it('fuera del alcance la ficha no existe (404)', function (string $quien, Closure $de) {
        $e = escenarioFichas();

        verFicha($e[$quien], $de($e))->assertNotFound();
    })->with([
        'coordinador de otro equipo' => ['c1', fn (array $e) => $e['l2']],
        'coordinador y otro coordinador' => ['c1', fn (array $e) => $e['c2']],
        'coordinador y él mismo' => ['c1', fn (array $e) => $e['c1']],
        'admin y un administrador' => ['admin', fn () => Usuario::factory()->admin()->create()],
        'admin y un candidato' => ['admin', fn () => Usuario::factory()->candidato()->create()],
        'admin y un testigo' => ['admin', fn () => Usuario::factory()->testigo()->create()],
        'admin y el soporte' => ['admin', fn () => Usuario::factory()->soporte()->create()],
    ]);

    it('un líder no puede ver fichas (403)', function () {
        $e = escenarioFichas();

        ingresarComo($e['l1'])->get(route('usuarios.index', ['ficha' => $e['l1']->id]))->assertForbidden();
        guardarFicha($e['l1'], $e['l1'], datosFicha($e))->assertForbidden();
    });

    it('la ficha solo llega cuando se pide (recarga parcial)', function () {
        $e = escenarioFichas();

        ingresarComo($e['admin'])->get(route('usuarios.index', ['ficha' => $e['l1']->id]))
            ->assertInertia(fn (Assert $p) => $p->missing('ficha'));
    });
});

describe('RF-FIC-02 Ver ficha', function () {
    it('trae los datos, el lugar, el coordinador y las estadísticas de sus registros', function () {
        $e = escenarioFichas();
        travelTo(now());
        $e['l1']->forceFill([
            'cedula' => '1122334', 'telefono' => '3001234567', 'municipio_id' => sanMartin()->id, 'puesto_id' => $e['puesto']->id,
            'mesa' => '4', 'barrio_id' => $e['barrio']->id, 'autorizacion_datos' => true, 'ficha_actualizada' => now()->subDay(),
        ])->save();
        Referido::factory()->de($e['l1'])->create(['cedula' => '500', 'mesa' => null, 'creado_en' => now()->subHours(3)]);
        $ultimo = Referido::factory()->de($e['l1'])->create(['cedula' => '600', 'creado_en' => now()->subHour()]);
        Referido::factory()->de($e['l2'])->create(['cedula' => '600']);
        Referido::factory()->de($e['l1'])->descartado()->create(['cedula' => '700']);

        verFicha($e['admin'], $e['l1'])->assertOk()
            ->assertJsonPath('props.ficha.nombre', 'Ana Pérez')
            ->assertJsonPath('props.ficha.rol_etiqueta', 'Líder')
            ->assertJsonPath('props.ficha.cedula', '1122334')
            ->assertJsonPath('props.ficha.municipio', 'San Martín (Meta)')
            ->assertJsonPath('props.ficha.departamento', 'Meta')
            ->assertJsonPath('props.ficha.puesto', 'Colegio Central')
            ->assertJsonPath('props.ficha.barrio', 'Centro')
            ->assertJsonPath('props.ficha.coordinador', ['codigo' => 'C-001', 'nombre' => 'Carla Gómez'])
            ->assertJsonPath('props.ficha.tiene_foto', false)
            ->assertJsonPath('props.ficha.ficha_actualizada', now()->subDay()->toIso8601String())
            ->assertJsonPath('props.ficha.estadisticas', [
                'registros' => 2, 'sin_mesa' => 1, 'duplicados' => 1, 'ultimo_registro' => $ultimo->creado_en->toIso8601String(),
            ])
            ->assertJsonPath('props.ficha.como_referido', []);
    });

    it('avisa que la cédula del líder también figura como referido de otros líderes', function () {
        $e = escenarioFichas();
        $e['l1']->forceFill(['cedula' => '1122334'])->save();
        Referido::factory()->de($e['l2'])->create(['cedula' => '1122334']);
        Referido::factory()->de($e['c1'])->create(['cedula' => '1122334']);
        Referido::factory()->de($e['c2'])->descartado()->create(['cedula' => '1122334']);

        verFicha($e['admin'], $e['l1'])->assertJsonPath('props.ficha.como_referido', [
            ['codigo' => 'C-001', 'nombre' => 'Carla Gómez'],
            ['codigo' => 'L-002', 'nombre' => 'Beto Ruiz'],
        ]);
    });

    it('el formulario recibe los puestos y barrios activos y la lista de municipios', function () {
        $e = escenarioFichas();
        Barrio::factory()->inactivo()->create(['nombre' => 'Viejo']);

        ingresarComo($e['admin'])->get(route('usuarios.index'))->assertInertia(fn (Assert $p) => $p->missing('catalogosFicha'));
        ingresarComo($e['admin'])->get(route('usuarios.index'), [
            ...cabecerasInertia(), 'X-Inertia-Partial-Component' => 'Usuarios/Index', 'X-Inertia-Partial-Data' => 'catalogosFicha',
        ])->assertJsonPath('props.catalogosFicha.barrios', [['id' => $e['barrio']->id, 'nombre' => 'Centro', 'municipio_id' => sanMartin()->id]])
            ->assertJsonPath('props.catalogosFicha.puestos.0.nombre', 'Colegio Central')
            ->assertJsonPath('props.catalogosFicha.municipio_predeterminado', sanMartin()->id);
    });
});

describe('RF-FIC-03 Guardar ficha', function () {
    it('el coordinador del líder completa la ficha: datos normalizados y fecha de actualización', function () {
        $e = escenarioFichas();
        travelTo(now());

        $respuesta = guardarFicha($e['c1'], $e['l1'], datosFicha($e, ['telefono' => '+57 300 123 4567', 'nombre' => '  Ana   María Pérez ']))
            ->assertRedirect(route('usuarios.index'))->assertSessionHasNoErrors();

        $l1 = $e['l1']->refresh();
        expect($l1->cedula)->toBe('1122334')
            ->and($l1->mesa)->toBe('4')
            ->and($l1->nombre)->toBe('Ana María Pérez')
            ->and($l1->telefono)->toBe('3001234567')
            ->and($l1->autorizacion_datos)->toBeTrue()
            ->and($l1->ficha_actualizada?->toIso8601String())->toBe(now()->toIso8601String())
            ->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Ficha guardada'])
            ->and(detallesDeAuditoria('ficha_actualizada'))->toBe(['L-001']);
    });

    it('sin autorización de datos se rechaza', function () {
        $e = escenarioFichas();

        guardarFicha($e['admin'], $e['l1'], datosFicha($e, ['autorizacion_datos' => false]))
            ->assertSessionHasErrors(['autorizacion_datos' => 'Debe confirmar que la persona autorizó el tratamiento de sus datos y su foto.']);
    });

    it('una cédula de ficha repetida en otro usuario se rechaza en el campo cédula', function () {
        $e = escenarioFichas();
        $e['l2']->forceFill(['cedula' => '1122334'])->save();

        guardarFicha($e['admin'], $e['l1'], datosFicha($e))->assertSessionHasErrors('cedula');
        // La propia no cuenta como repetida.
        guardarFicha($e['admin'], $e['l2'], datosFicha($e))->assertSessionHasNoErrors();
    });

    it('valida nombre, teléfono, cédula, mesa, lugar y barrio', function (array $cambios, string $campo) {
        $e = escenarioFichas();

        guardarFicha($e['admin'], $e['l1'], datosFicha($e, $cambios))->assertSessionHasErrors($campo);
    })->with([
        'nombre corto' => [['nombre' => 'Ana'], 'nombre'],
        'nombre largo' => [['nombre' => str_repeat('a', 101)], 'nombre'],
        'sin teléfono' => [['telefono' => ''], 'telefono'],
        'sin cédula' => [['cedula' => ''], 'cedula'],
        'cédula corta' => [['cedula' => '12'], 'cedula'],
        'mesa larga' => [['mesa' => '12345678901'], 'mesa'],
        'sin mesa' => [['mesa' => ''], 'mesa'],
        'sin barrio' => [['barrio_id' => null], 'barrio_id'],
        'sin municipio' => [['municipio_id' => null], 'municipio_id'],
    ]);

    it('el barrio es del municipio de votación o, si el municipio no tiene barrios, escrito a mano', function () {
        $e = escenarioFichas();
        $deGranada = Barrio::factory()->de(granada())->create(['nombre' => 'El Bosque']);

        guardarFicha($e['admin'], $e['l1'], datosFicha($e, ['barrio_id' => $deGranada->id]))
            ->assertSessionHasErrors(['barrio_id' => 'Elija un barrio o vereda de la lista.']);

        $enOtroMunicipio = ['municipio_id' => granada()->id, 'puesto_id' => null, 'puesto_texto' => 'Escuela rural', 'barrio_id' => $deGranada->id];
        guardarFicha($e['admin'], $e['l1'], datosFicha($e, $enOtroMunicipio))->assertSessionHasNoErrors();

        $sinBarrios = ['cedula' => '5566778', 'municipio_id' => sanMartin()->id, 'puesto_id' => $e['puesto']->id, 'barrio_id' => null, 'barrio_texto' => 'Vereda La Cumbre'];
        $e['barrio']->update(['activo' => false]);
        guardarFicha($e['admin'], $e['l2'], datosFicha($e, $sinBarrios))->assertSessionHasNoErrors();

        expect($e['l1']->refresh()->barrio_id)->toBe($deGranada->id)
            ->and($e['l2']->refresh()->only(['barrio_id', 'barrio_texto']))->toBe(['barrio_id' => null, 'barrio_texto' => 'Vereda La Cumbre']);
        verFicha($e['admin'], $e['l2'])->assertJsonPath('props.ficha.barrio', 'Vereda La Cumbre')
            ->assertJsonPath('props.ficha.barrio_texto', 'Vereda La Cumbre');
    });

    it('fuera del alcance no se guarda (404)', function () {
        $e = escenarioFichas();

        guardarFicha($e['c1'], $e['l2'], datosFicha($e))->assertNotFound();
    });

    it('el soporte guarda como el administrador, sin saltarse la autorización ni la cédula única', function () {
        $e = escenarioFichas();
        $soporte = Usuario::factory()->soporte()->create();
        $e['l2']->forceFill(['cedula' => '9999'])->save();

        guardarFicha($soporte, $e['l1'], datosFicha($e, ['autorizacion_datos' => false]))->assertSessionHasErrors('autorizacion_datos');
        guardarFicha($soporte, $e['l1'], datosFicha($e, ['cedula' => '9999']))->assertSessionHasErrors('cedula');
        guardarFicha($soporte, $e['l1'], datosFicha($e))->assertSessionHasNoErrors();
    });
});
