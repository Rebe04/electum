<?php

declare(strict_types=1);

use App\Enums\PersonaAlmacen;
use App\Enums\TipoMovimiento;
use App\Models\Barrio;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

use function Pest\Laravel\travelTo;

beforeEach(function () {
    // La entrega ofrece el municipio de la campaña para el lugar de una persona externa (RN-13).
    sanMartin();
});

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function registrarEnAlmacen(string $ruta, array $datos, ?Usuario $como = null): TestResponse
{
    return ingresarComo($como ?? Usuario::factory()->almacenista()->create())
        ->from(route(str_replace('.store', '.create', $ruta)))
        ->post(route($ruta), ['fecha' => now('America/Bogota')->toDateString(), ...$datos]);
}

/** @return array<string, Insumo> */
function bodega(): array
{
    return [
        'afiches' => Insumo::factory()->conExistencia(100)->create(['nombre' => 'Afiches']),
        'gorras' => Insumo::factory()->conExistencia(10)->create(['nombre' => 'Gorras']),
    ];
}

describe('RF-ALM-04 Registrar entrada', function () {
    it('suma cada línea a la existencia, guarda el movimiento y lo audita', function () {
        ['afiches' => $afiches, 'gorras' => $gorras] = bodega();

        registrarEnAlmacen('almacen.entradas.store', [
            'acta' => ' A-12 ', 'nota' => 'Donación de la sede',
            'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 50], ['insumo_id' => $gorras->id, 'cantidad' => 5]],
        ])->assertRedirect(route('almacen.entradas.create'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Entrada registrada']);

        $movimiento = MovimientoAlmacen::query()->with('lineas')->sole();

        expect([$afiches->fresh()?->existencia, $gorras->fresh()?->existencia])->toBe([150, 15])
            ->and($movimiento->only(['acta', 'nota', 'cedula']))->toBe(['acta' => 'A-12', 'nota' => 'Donación de la sede', 'cedula' => null])
            ->and($movimiento->tipo)->toBe(TipoMovimiento::Entrada)
            ->and($movimiento->lineas)->toHaveCount(2)
            ->and(detallesDeAuditoria('almacen_entrada'))->toBe(['2 insumo(s): 50 Afiches, 5 Gorras; acta A-12']);
    });

    it('valida fecha no futura, líneas de 1 a 30, cantidades y que no se repita el insumo', function () {
        ['afiches' => $afiches] = bodega();
        travelTo(now('America/Bogota')->setTime(23, 30));

        registrarEnAlmacen('almacen.entradas.store', ['fecha' => now('America/Bogota')->addDay()->toDateString(), 'lineas' => []])
            ->assertSessionHasErrors(['fecha' => 'La fecha no puede ser futura.', 'lineas']);
        registrarEnAlmacen('almacen.entradas.store', ['lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 0], ['insumo_id' => 999, 'cantidad' => 100001]]])
            ->assertSessionHasErrors(['lineas.0.cantidad', 'lineas.1.insumo_id', 'lineas.1.cantidad']);
        registrarEnAlmacen('almacen.entradas.store', ['lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 1], ['insumo_id' => $afiches->id, 'cantidad' => 2]]])
            ->assertSessionHasErrors(['lineas.1.insumo_id' => 'El insumo Afiches está repetido.']);
        registrarEnAlmacen('almacen.entradas.store', ['lineas' => array_fill(0, 31, ['insumo_id' => $afiches->id, 'cantidad' => 1])])
            ->assertSessionHasErrors(['lineas']);

        expect(MovimientoAlmacen::query()->exists())->toBeFalse()->and($afiches->fresh()?->existencia)->toBe(100);
    });

    it('no admite insumos inactivos', function () {
        $banderas = Insumo::factory()->inactivo()->create(['nombre' => 'Banderas']);

        registrarEnAlmacen('almacen.entradas.store', ['lineas' => [['insumo_id' => $banderas->id, 'cantidad' => 1]]])
            ->assertSessionHasErrors(['lineas.0.cantidad' => 'El insumo Banderas está inactivo.']);
    });

    it('el formulario trae los insumos activos y la fecha de hoy', function () {
        bodega();
        Insumo::factory()->inactivo()->create(['nombre' => 'Banderas']);

        ingresarComo(Usuario::factory()->almacenista()->create())->get(route('almacen.entradas.create'))
            ->assertInertia(fn (Assert $p) => $p->component('Almacen/Entrada')
                ->where('insumos', fn (Collection $i) => $i->pluck('nombre')->all() === ['Afiches', 'Gorras'])
                ->where('hoy', now('America/Bogota')->toDateString()));
    });
});

/**
 * Busca la cédula como la pantalla (POST): vuelve a la pantalla con la marca de la búsqueda.
 *
 * @return string La dirección de la pantalla con la marca.
 */
function urlDeBusqueda(TestCase $caso, string $cedula, string $pantalla = 'almacen.entregas.create'): string
{
    $respuesta = $caso->post(route('almacen.persona.buscar'), ['cedula' => $cedula, 'pantalla' => $pantalla === 'almacen.devoluciones.create' ? 'devolucion' : 'entrega'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $url = (string) $respuesta->headers->get('Location');
    expect($url)->toMatch('/^'.preg_quote(route($pantalla), '/').'\\?busqueda=[A-Za-z0-9]{20,}$/');

    return $url;
}

/** La marca de la búsqueda en la dirección de la pantalla. */
function marcaDe(string $url): string
{
    expect(preg_match('/[?&]busqueda=([A-Za-z0-9]+)/', $url, $partes))->toBe(1);

    return $partes[1];
}

/**
 * Busca la cédula y devuelve la pantalla con la persona.
 *
 * @return TestResponse<Response>
 */
function buscarEnAlmacen(TestCase $caso, string $cedula, string $pantalla = 'almacen.entregas.create'): TestResponse
{
    return $caso->get(urlDeBusqueda($caso, $cedula, $pantalla));
}

describe('RF-ALM-05 Buscar a la persona por cédula', function () {
    it('encuentra un usuario activo con ficha, sin su teléfono ni su líder, y audita la búsqueda', function () {
        $municipio = sanMartin();
        $barrio = Barrio::factory()->create(['nombre' => 'El Prado', 'municipio_id' => $municipio->id]);
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-010', 'nombre' => 'Luis Rojas', 'cedula' => '5555', 'municipio_id' => $municipio->id, 'barrio_id' => $barrio->id]);

        buscarEnAlmacen(ingresarComo(Usuario::factory()->almacenista()->create()), '5.555')
            ->assertInertia(fn (Assert $p) => $p->component('Almacen/Entrega')->where('persona', fn (Collection $persona) => $persona->except('busqueda')->all() === [
                'cedula' => '5555', 'encontrada' => true, 'tipo' => 'usuario', 'nombre' => 'Luis Rojas',
                'etiqueta' => 'Usuario · Líder', 'lugar' => 'El Prado · San Martín (Meta)', 'tenencias' => [],
            ]));

        expect(detallesDeAuditoria('almacen_cedula'))->toBe(["cédula 5555: usuario {$lider->codigo}"]);
    });

    it('si no es usuario busca entre los referidos activos, el más antiguo', function () {
        Referido::factory()->create(['cedula' => '7777', 'nombre_completo' => 'María López']);
        Referido::factory()->create(['cedula' => '7777', 'nombre_completo' => 'Maria Lopez Dup']);
        Referido::factory()->create(['cedula' => '8888', 'estado' => 'descartado']);
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());

        buscarEnAlmacen($caso, '7777')
            ->assertInertia(fn (Assert $p) => $p->where('persona.tipo', 'referido')->where('persona.nombre', 'María López')->where('persona.etiqueta', 'Referido'));
        buscarEnAlmacen($caso, '8888')
            ->assertInertia(fn (Assert $p) => $p->where('persona.encontrada', false)->where('persona.nombre', null));

        expect(detallesDeAuditoria('almacen_cedula'))->toBe(['cédula 7777: referido', 'cédula 8888: no encontrada']);
    });

    it('la persona se recuerda sin volver a auditar: recargar o un error del formulario no la pierden', function () {
        ['afiches' => $afiches] = bodega();
        Referido::factory()->create(['cedula' => '7777', 'nombre_completo' => 'María López']);
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());
        $url = urlDeBusqueda($caso, '7777');
        $caso->get($url)->assertInertia(fn (Assert $p) => $p->where('persona.nombre', 'María López'));

        // El error vuelve a la pantalla con la marca que envió, aunque no se sepa de dónde vino.
        $caso->post(route('almacen.entregas.store'), [
            'fecha' => now('America/Bogota')->toDateString(), 'busqueda' => marcaDe($url), 'cedula' => '7777', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 999]],
        ])->assertRedirect($url)->assertSessionHasErrors('lineas.0.cantidad');
        $caso->get($url)->assertInertia(fn (Assert $p) => $p->where('persona.nombre', 'María López'));

        expect(detallesDeAuditoria('almacen_cedula'))->toBe(['cédula 7777: referido']);

        // Al guardar se olvida.
        $caso->post(route('almacen.entregas.store'), [
            'fecha' => now('America/Bogota')->toDateString(), 'cedula' => '7777', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 1]],
        ])->assertRedirect(route('almacen.entregas.create'));
        $caso->get($url)->assertInertia(fn (Assert $p) => $p->where('persona', null));
    });

    it('al volver a entrar a la pantalla no queda la persona anterior precargada', function () {
        Referido::factory()->create(['cedula' => '7777', 'nombre_completo' => 'María López']);
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());
        $url = urlDeBusqueda($caso, '7777');

        // Desde el menú o los botones (sin la marca) la pantalla está vacía, también la otra.
        $caso->get(route('almacen.entregas.create'))->assertInertia(fn (Assert $p) => $p->where('persona', null));
        $caso->get(str_replace(route('almacen.entregas.create'), route('almacen.devoluciones.create'), $url))
            ->assertInertia(fn (Assert $p) => $p->where('persona', null));
        $caso->get(route('almacen.entregas.create', ['busqueda' => 'otra-marca']))->assertInertia(fn (Assert $p) => $p->where('persona', null));

        // Una búsqueda nueva reemplaza la anterior.
        $nueva = urlDeBusqueda($caso, '8888', 'almacen.devoluciones.create');
        $caso->get($url)->assertInertia(fn (Assert $p) => $p->where('persona', null));
        $caso->get($nueva)->assertInertia(fn (Assert $p) => $p->where('persona.cedula', '8888'));
    });

    it('el error de una devolución vuelve a la pantalla con la persona', function () {
        ['afiches' => $afiches] = bodega();
        registrarEnAlmacen('almacen.entregas.store', [
            'cedula' => '4444', 'nombre' => 'Pedro Externo', 'telefono' => '3001112233',
            'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 3]],
        ])->assertSessionHasNoErrors();
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());
        $url = urlDeBusqueda($caso, '4444', 'almacen.devoluciones.create');

        $caso->post(route('almacen.devoluciones.store'), [
            'fecha' => now('America/Bogota')->toDateString(), 'busqueda' => marcaDe($url), 'cedula' => '4444', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 9]],
        ])->assertRedirect($url)->assertSessionHasErrors('lineas.0.cantidad');
    });

    it('con dos pestañas, el error de la primera no le muestra la persona de la segunda', function () {
        ['afiches' => $afiches] = bodega();
        Referido::factory()->create(['cedula' => '7777']);
        Referido::factory()->create(['cedula' => '8888']);
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());
        $primera = urlDeBusqueda($caso, '7777');
        urlDeBusqueda($caso, '8888');

        $caso->post(route('almacen.entregas.store'), [
            'fecha' => now('America/Bogota')->toDateString(), 'busqueda' => marcaDe($primera), 'cedula' => '7777', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 999]],
        ])->assertRedirect(route('almacen.entregas.create'))->assertSessionHasErrors('lineas.0.cantidad');
    });

    it('sin búsqueda no hay persona; una cédula inválida vuelve con el error y no se audita', function () {
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());

        $caso->get(route('almacen.entregas.create'))->assertInertia(fn (Assert $p) => $p->where('persona', null));
        $caso->from(route('almacen.devoluciones.create'))->post(route('almacen.persona.buscar'), ['cedula' => '12'])
            ->assertRedirect(route('almacen.entregas.create'))
            ->assertSessionHasErrors('cedula');

        expect(detallesDeAuditoria('almacen_cedula'))->toBe([]);
    });

    it('permite 30 búsquedas por minuto; abrir la pantalla no cuenta', function () {
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());

        for ($i = 0; $i < 30; $i++) {
            $caso->get(urlDeBusqueda($caso, (string) (1000 + $i), 'almacen.devoluciones.create'))->assertOk();
        }

        $caso->from(route('almacen.devoluciones.create'))->post(route('almacen.persona.buscar'), ['cedula' => '2000'])
            ->assertRedirect(route('almacen.entregas.create'))
            ->assertSessionHasErrors(['cedula' => 'Demasiadas búsquedas seguidas. Espere un momento.']);
    });

    it('a quien ya recibió como persona externa lo encuentra con los datos de su último movimiento', function () {
        ['afiches' => $afiches] = bodega();
        registrarEnAlmacen('almacen.entregas.store', [
            'cedula' => '4444', 'nombre' => 'Pedro Externo', 'telefono' => '3001112233',
            'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 3]],
        ])->assertSessionHasNoErrors();

        buscarEnAlmacen(ingresarComo(Usuario::factory()->almacenista()->create()), '4444', 'almacen.devoluciones.create')
            ->assertInertia(fn (Assert $p) => $p->component('Almacen/Devolucion')
                ->where('persona.tipo', 'externa')->where('persona.nombre', 'Pedro Externo')->where('persona.etiqueta', 'Persona externa')
                ->where('persona.tenencias', [['insumo_id' => $afiches->id, 'nombre' => 'Afiches', 'unidad' => 'unidades', 'cantidad' => 3, 'activo' => true]]));
    });

    it('coordinadores y líderes no buscan (403)', function (string $rol) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->post(route('almacen.persona.buscar'), ['cedula' => '1234'])->assertForbidden();
    })->with(['coordinador', 'lider']);
});

describe('RF-ALM-06 Entregar', function () {
    it('a un usuario: resta la existencia y guarda su tipo, cédula, nombre y lugar del momento', function () {
        ['afiches' => $afiches] = bodega();
        $municipio = sanMartin();
        $barrio = Barrio::factory()->create(['municipio_id' => $municipio->id]);
        $coordinador = Usuario::factory()->coordinador()->create(['nombre' => 'Carla Gómez', 'cedula' => '1234', 'telefono' => '3009998877', 'municipio_id' => $municipio->id, 'barrio_id' => $barrio->id]);

        registrarEnAlmacen('almacen.entregas.store', [
            'cedula' => '1234', 'nombre' => 'Otro Nombre', 'telefono' => '3111111111',
            'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 40]],
        ])->assertRedirect(route('almacen.entregas.create'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Entrega registrada']);

        expect($afiches->fresh()?->existencia)->toBe(60)
            ->and(MovimientoAlmacen::query()->sole()->only(['persona_tipo', 'usuario_id', 'cedula', 'nombre', 'telefono', 'municipio_id', 'barrio_id']))->toBe([
                'persona_tipo' => PersonaAlmacen::Usuario, 'usuario_id' => $coordinador->id, 'cedula' => '1234', 'nombre' => 'Carla Gómez',
                'telefono' => null, 'municipio_id' => $municipio->id, 'barrio_id' => $barrio->id,
            ])
            ->and(detallesDeAuditoria('almacen_entrega'))->toBe(['Carla Gómez (C.C. 1234): 40 Afiches']);
    });

    it('a una persona externa: pide nombre y teléfono; el lugar es opcional pero con municipio pide el barrio', function () {
        ['gorras' => $gorras] = bodega();
        $municipio = sanMartin();
        $barrio = Barrio::factory()->create(['municipio_id' => $municipio->id]);
        $linea = ['lineas' => [['insumo_id' => $gorras->id, 'cantidad' => 2]]];

        registrarEnAlmacen('almacen.entregas.store', ['cedula' => '999', ...$linea])->assertSessionHasErrors(['nombre', 'telefono']);
        registrarEnAlmacen('almacen.entregas.store', ['cedula' => '999', 'nombre' => 'Ana Externa', 'telefono' => '3001234567', 'municipio_id' => $municipio->id, ...$linea])
            ->assertSessionHasErrors(['barrio_id']);
        registrarEnAlmacen('almacen.entregas.store', ['cedula' => '999', 'nombre' => 'Ana Externa', 'telefono' => '+57 300 123 4567', 'municipio_id' => $municipio->id, 'barrio_id' => $barrio->id, ...$linea])
            ->assertSessionHasNoErrors();
        registrarEnAlmacen('almacen.entregas.store', ['cedula' => '1000', 'nombre' => 'Sin Lugar Nadie', 'telefono' => '3001234567', ...$linea])
            ->assertSessionHasNoErrors();

        expect(MovimientoAlmacen::query()->orderBy('id')->get()->map->only(['persona_tipo', 'nombre', 'telefono', 'barrio_id', 'municipio_id'])->all())->toBe([
            ['persona_tipo' => PersonaAlmacen::Externa, 'nombre' => 'Ana Externa', 'telefono' => '3001234567', 'barrio_id' => $barrio->id, 'municipio_id' => $municipio->id],
            ['persona_tipo' => PersonaAlmacen::Externa, 'nombre' => 'Sin Lugar Nadie', 'telefono' => '3001234567', 'barrio_id' => null, 'municipio_id' => null],
        ])->and($gorras->fresh()?->existencia)->toBe(6);
    });

    it('nunca entrega más de lo que hay en bodega ni un insumo inactivo', function () {
        ['afiches' => $afiches, 'gorras' => $gorras] = bodega();
        $gorras->update(['activo' => false]);

        registrarEnAlmacen('almacen.entregas.store', [
            'cedula' => '999', 'nombre' => 'Ana Externa', 'telefono' => '3001234567',
            'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 101], ['insumo_id' => $gorras->id, 'cantidad' => 1]],
        ])->assertSessionHasErrors([
            'lineas.0.cantidad' => 'Solo quedan 100 unidades de Afiches.',
            'lineas.1.cantidad' => 'El insumo Gorras está inactivo.',
        ]);

        expect(MovimientoAlmacen::query()->exists())->toBeFalse()->and($afiches->fresh()?->existencia)->toBe(100);
    });
});

describe('RF-ALM-06 Recibir devoluciones', function () {
    it('suma a la existencia lo que devuelve quien recibió, también de un insumo ya inactivo', function () {
        ['afiches' => $afiches, 'gorras' => $gorras] = bodega();
        Referido::factory()->create(['cedula' => '7777', 'nombre_completo' => 'María López']);
        registrarEnAlmacen('almacen.entregas.store', ['cedula' => '7777', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 30], ['insumo_id' => $gorras->id, 'cantidad' => 4]]]);
        $gorras->update(['activo' => false]);

        registrarEnAlmacen('almacen.devoluciones.store', ['cedula' => '7777', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 10], ['insumo_id' => $gorras->id, 'cantidad' => 4]]])
            ->assertRedirect(route('almacen.devoluciones.create'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Devolución registrada']);

        expect([$afiches->fresh()?->existencia, $gorras->fresh()?->existencia])->toBe([80, 10])
            ->and(MovimientoAlmacen::query()->latest('id')->first()?->persona_tipo)->toBe(PersonaAlmacen::Referido)
            ->and(detallesDeAuditoria('almacen_devolucion'))->toBe(['María López (C.C. 7777): 10 Afiches, 4 Gorras']);
    });

    it('nadie devuelve más de lo que tiene en su poder, contando devoluciones y anulados', function () {
        ['afiches' => $afiches, 'gorras' => $gorras] = bodega();
        Referido::factory()->create(['cedula' => '7777', 'nombre_completo' => 'María López']);
        registrarEnAlmacen('almacen.entregas.store', ['cedula' => '7777', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 30]]]);
        registrarEnAlmacen('almacen.entregas.store', ['cedula' => '7777', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 50]]]);
        MovimientoAlmacen::query()->latest('id')->firstOrFail()->forceFill(['anulado_en' => now(), 'motivo_anulacion' => 'Prueba de anulado'])->save();
        registrarEnAlmacen('almacen.devoluciones.store', ['cedula' => '7777', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 20]]]);

        registrarEnAlmacen('almacen.devoluciones.store', ['cedula' => '7777', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 11], ['insumo_id' => $gorras->id, 'cantidad' => 1]]])
            ->assertSessionHasErrors([
                'lineas.0.cantidad' => 'María López solo tiene 10 unidades de Afiches.',
                'lineas.1.cantidad' => 'María López solo tiene 0 unidades de Gorras.',
            ]);
    });

    it('una cédula sin movimientos ni registro no tiene nada por devolver', function () {
        ['afiches' => $afiches] = bodega();

        registrarEnAlmacen('almacen.devoluciones.store', ['cedula' => '31337', 'lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 1]]])
            ->assertSessionHasErrors(['cedula' => 'Esta persona no tiene insumos por devolver.']);
    });
});

describe('RF-ALM-01 Quién registra movimientos', function () {
    it('el admin y el soporte también; coordinadores y líderes no (403)', function (string $rol, bool $puede) {
        ['afiches' => $afiches] = bodega();
        $respuesta = registrarEnAlmacen('almacen.entradas.store', ['lineas' => [['insumo_id' => $afiches->id, 'cantidad' => 1]]], Usuario::factory()->{$rol}()->create());

        $puede ? $respuesta->assertSessionHasNoErrors() : $respuesta->assertForbidden();
        expect(MovimientoAlmacen::query()->exists())->toBe($puede);
    })->with([
        'admin' => ['admin', true],
        'soporte' => ['soporte', true],
        'coordinador' => ['coordinador', false],
        'líder' => ['lider', false],
    ]);
});
