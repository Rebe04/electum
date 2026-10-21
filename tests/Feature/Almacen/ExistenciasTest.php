<?php

declare(strict_types=1);

use App\Enums\TipoMovimiento;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

/** Movimiento con una línea, sin tocar la existencia (las reglas se prueban con las acciones). */
function movimientoDe(TipoMovimiento $tipo, Insumo $insumo, int $cantidad, bool $anulado = false): MovimientoAlmacen
{
    $persona = $tipo === TipoMovimiento::Entrada ? [] : ['persona_tipo' => 'externa', 'cedula' => '123456', 'nombre' => 'Ana Pérez'];
    $movimiento = MovimientoAlmacen::factory()->create(['tipo' => $tipo, ...$persona]);
    $movimiento->lineas()->create(['insumo_id' => $insumo->id, 'cantidad' => $cantidad]);

    if ($anulado) {
        $movimiento->forceFill(['anulado_en' => now(), 'motivo_anulacion' => 'Error de digitación'])->save();
    }

    return $movimiento;
}

describe('RF-ALM-02 Existencias', function () {
    it('muestra cada insumo con su estado de alerta y lo entregado, y las cifras de la bodega', function () {
        $afiches = Insumo::factory()->conExistencia(0)->create(['nombre' => 'Afiches', 'minimo_alerta' => 10]);
        $gorras = Insumo::factory()->conExistencia(8)->create(['nombre' => 'gorras', 'minimo_alerta' => 10]);
        $pendones = Insumo::factory()->conExistencia(40)->create(['nombre' => 'Pendones', 'minimo_alerta' => 10]);
        Insumo::factory()->inactivo()->conExistencia(5)->create(['nombre' => 'Banderas']);
        Insumo::factory()->inactivo()->create(['nombre' => 'Camisetas']);
        movimientoDe(TipoMovimiento::Entrega, $pendones, 12);
        movimientoDe(TipoMovimiento::Devolucion, $pendones, 2);
        movimientoDe(TipoMovimiento::Entrega, $pendones, 100, anulado: true);
        movimientoDe(TipoMovimiento::Entrada, $pendones, 50);

        ingresarComo(Usuario::factory()->almacenista()->create())->get(route('almacen.index'))
            ->assertInertia(fn (Assert $p) => $p->component('Almacen/Index')
                ->where('cifras', ['insumos' => 3, 'unidades' => 48, 'por_agotarse' => 2])
                ->where('insumos', fn (Collection $insumos) => $insumos->map(fn ($i) => [$i['nombre'], $i['existencia'], $i['estado'], $i['entregadas'], $i['activo']])->all() === [
                    ['Afiches', 0, 'agotado', 0, true],
                    ['gorras', 8, 'pocas', 0, true],
                    ['Pendones', 40, 'normal', 10, true],
                    ['Banderas', 5, 'normal', 0, false],
                ]));

        expect($afiches->agotado())->toBeTrue()->and($gorras->fresh()?->porAgotarse())->toBeTrue();
    });

    it('lo ven el admin y el soporte; los demás roles no (403)', function (string $rol, int $estado) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('almacen.index'))->assertStatus($estado);
    })->with([
        'admin' => ['admin', 200],
        'soporte' => ['soporte', 200],
        'coordinador' => ['coordinador', 403],
        'líder' => ['lider', 403],
        'encuestador' => ['encuestador', 403],
    ]);
});
