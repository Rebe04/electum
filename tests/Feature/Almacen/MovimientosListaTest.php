<?php

declare(strict_types=1);

use App\Actions\Almacen\RegistrarMovimiento;
use App\Enums\PersonaAlmacen;
use App\Enums\TipoMovimiento;
use App\Models\Barrio;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\Referido;
use App\Models\Usuario;
use App\Support\Almacen\PersonaEnAlmacen;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/** Movimiento registrado con la acción (afecta existencias), con una línea. */
function movimientoAlmacen(TipoMovimiento $tipo, Insumo $insumo, int $cantidad, ?string $cedula = null, string $fecha = '2026-10-10'): MovimientoAlmacen
{
    $persona = $cedula === null ? null : new PersonaEnAlmacen(PersonaAlmacen::Externa, $cedula, 'Pedro Pérez', '3001234567');

    return app(RegistrarMovimiento::class)->handle(
        Usuario::query()->where('codigo', 'ALM-777')->first() ?? Usuario::factory()->almacenista()->create(['codigo' => 'ALM-777', 'nombre' => 'Bodega']),
        $tipo,
        ['fecha' => $fecha, 'acta' => null, 'nota' => null, 'lineas' => [['insumo_id' => $insumo->id, 'cantidad' => $cantidad]]],
        $persona,
    );
}

/**
 * @return TestResponse<Response>
 */
function anularMovimiento(MovimientoAlmacen $movimiento, string $motivo = 'Cantidad mal escrita', ?Usuario $como = null): TestResponse
{
    return ingresarComo($como ?? Usuario::factory()->almacenista()->create())
        ->from(route('almacen.movimientos.index'))
        ->post(route('almacen.movimientos.anular', $movimiento), ['motivo' => $motivo]);
}

/**
 * @param  TestResponse<Response>  $respuesta
 * @return array<string, list<array<int, mixed>>>
 */
function excelDelAlmacen(TestResponse $respuesta): array
{
    $respuesta->assertOk();
    $ruta = tempnam(sys_get_temp_dir(), 'almacen').'.xlsx';
    file_put_contents($ruta, $respuesta->streamedContent());

    return leerLibro($ruta);
}

describe('RF-ALM-07 Movimientos', function () {
    it('"Hasta" antes de "Desde" es un error en Hasta, en la lista y en el Excel', function () {
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());

        $caso->from(route('almacen.movimientos.index'))->get(route('almacen.movimientos.index', ['desde' => '2026-10-21', 'hasta' => '2026-10-20']))
            ->assertRedirect(route('almacen.movimientos.index'))
            ->assertSessionHasErrors(['hasta' => 'La fecha final no puede ser anterior a la inicial.']);
        $caso->from(route('almacen.movimientos.index'))->get(route('almacen.movimientos.excel', ['desde' => '2026-10-21', 'hasta' => '2026-10-20']))
            ->assertSessionHasErrors('hasta');
        $caso->get(route('almacen.movimientos.index', ['desde' => '2026-10-21', 'hasta' => '2026-10-21']))->assertOk();
    });

    it('lista lo más reciente primero, con persona, lugar, quién registró y los filtros', function () {
        $municipio = sanMartin();
        $afiches = Insumo::factory()->create(['nombre' => 'Afiches']);
        $gorras = Insumo::factory()->create(['nombre' => 'Gorras']);
        $entrada = movimientoAlmacen(TipoMovimiento::Entrada, $afiches, 100, fecha: '2026-10-01');
        movimientoAlmacen(TipoMovimiento::Entrada, $gorras, 10, fecha: '2026-10-05');
        $entrega = movimientoAlmacen(TipoMovimiento::Entrega, $afiches, 5, '4444', '2026-10-05');
        $entrega->forceFill(['municipio_id' => $municipio->id, 'barrio_texto' => 'La Esperanza'])->save();
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());

        $caso->get(route('almacen.movimientos.index'))
            ->assertInertia(fn (Assert $p) => $p->component('Almacen/Movimientos')
                ->where('movimientos.data.0.id', $entrega->id)
                ->where('movimientos.data.0.persona', ['nombre' => 'Pedro Pérez', 'cedula' => '4444', 'tipo' => 'Persona externa'])
                ->where('movimientos.data.0.lugar', 'La Esperanza · San Martín (Meta)')
                ->where('movimientos.data.0.registro', 'ALM-777 · Bodega')
                ->where('movimientos.data.2.id', $entrada->id)
                ->where('movimientos.data.2.persona', null));
        $caso->get(route('almacen.movimientos.index', ['tipo' => 'entrada', 'insumo' => $afiches->id]))
            ->assertInertia(fn (Assert $p) => $p->has('movimientos.data', 1)->where('movimientos.data.0.id', $entrada->id));
        $caso->get(route('almacen.movimientos.index', ['desde' => '2026-10-02', 'hasta' => '2026-10-05', 'cedula' => '4.444']))
            ->assertInertia(fn (Assert $p) => $p->has('movimientos.data', 1)->where('filtros.cedula', '4444'));
        $caso->get(route('almacen.movimientos.index', ['tipo' => 'robo', 'desde' => '2026-13-40', 'insumo' => 'x']))
            ->assertInertia(fn (Assert $p) => $p->has('movimientos.data', 3)->where('filtros', ['tipo' => null, 'insumo' => null, 'desde' => null, 'hasta' => null, 'cedula' => null]));
    });

    it('anular revierte la existencia, guarda quién y por qué, y lo audita', function () {
        $afiches = Insumo::factory()->create(['nombre' => 'Afiches']);
        movimientoAlmacen(TipoMovimiento::Entrada, $afiches, 100);
        $entrega = movimientoAlmacen(TipoMovimiento::Entrega, $afiches, 30, '4444');
        $almacenista = Usuario::factory()->almacenista()->create();

        anularMovimiento($entrega, '  Cantidad   mal escrita ', $almacenista)
            ->assertRedirect(route('almacen.movimientos.index'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Movimiento anulado']);

        expect($afiches->fresh()?->existencia)->toBe(100)
            ->and($entrega->fresh()?->only(['anulado_por', 'motivo_anulacion']))->toBe(['anulado_por' => $almacenista->id, 'motivo_anulacion' => 'Cantidad mal escrita'])
            ->and(detallesDeAuditoria('almacen_anulacion'))->toBe(["Entrega {$entrega->id}: Cantidad mal escrita"]);

        anularMovimiento($entrega)->assertSessionHasErrors(['motivo' => 'Este movimiento ya está anulado.']);
        expect($afiches->fresh()?->existencia)->toBe(100);
    });

    it('no anula si la bodega quedaría en negativo ni si la persona tiene devoluciones', function () {
        $afiches = Insumo::factory()->create(['nombre' => 'Afiches']);
        $entrada = movimientoAlmacen(TipoMovimiento::Entrada, $afiches, 50);
        $entrega = movimientoAlmacen(TipoMovimiento::Entrega, $afiches, 40, '4444');
        $devolucion = movimientoAlmacen(TipoMovimiento::Devolucion, $afiches, 30, '4444');
        movimientoAlmacen(TipoMovimiento::Entrega, $afiches, 35, '5555');

        anularMovimiento($entrada)->assertSessionHasErrors(['motivo' => 'No se puede anular: la bodega ya no tiene esas unidades.']);
        anularMovimiento($devolucion)->assertSessionHasErrors(['motivo' => 'No se puede anular: la bodega ya no tiene esas unidades.']);
        anularMovimiento($entrega)->assertSessionHasErrors(['motivo' => 'Primero anule las devoluciones de esta persona.']);

        expect($afiches->fresh()?->existencia)->toBe(5)
            ->and(MovimientoAlmacen::query()->whereNotNull('anulado_en')->exists())->toBeFalse();
    });

    it('pide un motivo de 5 a 200 caracteres', function () {
        $afiches = Insumo::factory()->create();
        $entrada = movimientoAlmacen(TipoMovimiento::Entrada, $afiches, 5);

        anularMovimiento($entrada, 'mal')->assertSessionHasErrors('motivo');
        anularMovimiento($entrada, str_repeat('a', 201))->assertSessionHasErrors('motivo');
    });

    it('un anulado deja de contar en existencias y en lo que tiene la persona', function () {
        $afiches = Insumo::factory()->create(['nombre' => 'Afiches']);
        movimientoAlmacen(TipoMovimiento::Entrada, $afiches, 50);
        $entrega = movimientoAlmacen(TipoMovimiento::Entrega, $afiches, 20, '4444');
        anularMovimiento($entrega)->assertSessionHasNoErrors();

        ingresarComo(Usuario::factory()->almacenista()->create())->get(route('almacen.index'))
            ->assertInertia(fn (Assert $p) => $p->where('insumos.0.existencia', 50)->where('insumos.0.entregadas', 0));
        $caso = ingresarComo(Usuario::factory()->almacenista()->create());
        $url = (string) $caso->post(route('almacen.persona.buscar'), ['cedula' => '4444', 'pantalla' => 'devolucion'])->headers->get('Location');
        $caso->get($url)->assertInertia(fn (Assert $p) => $p->where('persona.cedula', '4444')->where('persona.tenencias', []));
    });

    it('un barrio guardado en un movimiento ya no se puede eliminar de las listas', function () {
        $barrio = Barrio::factory()->create(['municipio_id' => sanMartin()->id]);
        $movimiento = movimientoAlmacen(TipoMovimiento::Entrada, Insumo::factory()->create(), 1);
        expect($barrio->enUso())->toBeFalse();

        MovimientoAlmacen::query()->whereKey($movimiento->id)->update(['barrio_id' => $barrio->id]);

        expect($barrio->enUso())->toBeTrue();
    });

    it('el referido eliminado deja el movimiento con sus datos', function () {
        $referido = Referido::factory()->create(['cedula' => '7777', 'nombre_completo' => 'María López']);
        $movimiento = MovimientoAlmacen::factory()->create(['tipo' => TipoMovimiento::Entrega, 'persona_tipo' => 'referido', 'referido_id' => $referido->id, 'cedula' => '7777', 'nombre' => 'María López']);

        $referido->delete();

        expect($movimiento->fresh()?->only(['referido_id', 'nombre']))->toBe(['referido_id' => null, 'nombre' => 'María López']);
    });
});

describe('RF-ALM-08 Excel de movimientos', function () {
    it('el almacenista descarga movimientos (una fila por línea, con anulados) y existencias, y se audita', function () {
        $afiches = Insumo::factory()->create(['nombre' => 'Afiches', 'minimo_alerta' => 80]);
        movimientoAlmacen(TipoMovimiento::Entrada, $afiches, 100, fecha: '2026-10-01');
        $entrega = movimientoAlmacen(TipoMovimiento::Entrega, $afiches, 30, '4444', '2026-10-02');
        anularMovimiento($entrega);
        movimientoAlmacen(TipoMovimiento::Entrega, $afiches, 25, '4444', '2026-10-03');
        $almacenista = Usuario::factory()->almacenista()->create(['codigo' => 'ALM-001']);

        $respuesta = ingresarComo($almacenista)->get(route('almacen.movimientos.excel', ['tipo' => 'entrega']));
        $libro = excelDelAlmacen($respuesta);

        expect($respuesta->headers->get('Content-Disposition'))->toContain('almacen-movimientos-')
            ->and(array_keys($libro))->toBe(['Movimientos', 'Existencias'])
            ->and($libro['Movimientos'][2])->toBe(['Fecha', 'Tipo', 'Insumo', 'Cantidad', 'Unidad', 'Persona', 'Cédula', 'Tipo de persona', 'Teléfono', 'Municipio', 'Barrio o vereda', 'Acta', 'Nota', 'Registró', 'Anulado', 'Motivo de anulación', 'Recibido'])
            ->and(array_slice($libro['Movimientos'], 3))->toHaveCount(2)
            ->and($libro['Movimientos'][3][0])->toBe('2026-10-03')
            ->and($libro['Movimientos'][4][14])->toBe('Sí')
            ->and($libro['Existencias'][3])->toBe(['Afiches', 'unidades', 75, 80, 25, 'Quedan pocas'])
            ->and(detallesDeAuditoria('almacen_exportado'))->toBe(['tipo: entrega: 2 filas']);
    });

    it('coordinadores y líderes no descargan (403)', function (string $rol) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('almacen.movimientos.excel'))->assertForbidden();
    })->with(['coordinador', 'lider']);
});
