<?php

declare(strict_types=1);

use App\Actions\Almacen\AnularMovimiento;
use App\Actions\Almacen\RegistrarMovimiento;
use App\Enums\PersonaAlmacen;
use App\Enums\TipoMovimiento;
use App\Models\Barrio;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\Usuario;
use App\Support\Almacen\PersonaEnAlmacen;
use Inertia\Testing\AssertableInertia as Assert;

/** Entrega o devolución a una persona externa con este lugar. */
function entregaEnLugar(TipoMovimiento $tipo, Insumo $insumo, int $cantidad, string $cedula, ?int $municipio, ?int $barrio = null, ?string $barrioTexto = null): MovimientoAlmacen
{
    return app(RegistrarMovimiento::class)->handle(
        Usuario::factory()->almacenista()->create(),
        $tipo,
        ['fecha' => '2026-10-10', 'acta' => null, 'nota' => null, 'lineas' => [['insumo_id' => $insumo->id, 'cantidad' => $cantidad]]],
        new PersonaEnAlmacen(PersonaAlmacen::Externa, $cedula, 'Persona Externa', '3001234567', $municipio, $barrio, $barrioTexto),
    );
}

describe('RF-ALM-10 Mapa de entregas', function () {
    it('suma unidades netas y personas por zona, por municipio y sin lugar, sin anuladas', function () {
        $sanMartin = sanMartin();
        $granada = granada();
        $prado = Barrio::factory()->create(['nombre' => 'El Prado', 'municipio_id' => $sanMartin->id]);
        $afiches = Insumo::factory()->conExistencia(1000)->create(['nombre' => 'Afiches']);
        $gorras = Insumo::factory()->conExistencia(1000)->create(['nombre' => 'Gorras']);

        entregaEnLugar(TipoMovimiento::Entrega, $afiches, 50, '111', $sanMartin->id, $prado->id);
        entregaEnLugar(TipoMovimiento::Entrega, $gorras, 10, '222', $sanMartin->id, $prado->id);
        entregaEnLugar(TipoMovimiento::Devolucion, $afiches, 20, '111', $sanMartin->id, $prado->id);
        entregaEnLugar(TipoMovimiento::Entrega, $afiches, 7, '333', $sanMartin->id, null, 'Vereda Altamira');
        entregaEnLugar(TipoMovimiento::Entrega, $afiches, 4, '444', $granada->id, null, 'Centro');
        entregaEnLugar(TipoMovimiento::Entrega, $afiches, 3, '555', null);
        $anulada = entregaEnLugar(TipoMovimiento::Entrega, $afiches, 100, '666', $sanMartin->id, $prado->id);
        app(AnularMovimiento::class)->handle(adminAlmacen(), $anulada, 'Prueba del mapa');

        ingresarComo(adminAlmacen())->get(route('almacen.mapa'))
            ->assertInertia(fn (Assert $p) => $p->component('Almacen/Mapa')
                ->where('datos.total', 54)
                ->where('datos.sin_lugar', 3)
                ->where('datos.municipios', [
                    ['departamento' => 'Meta', 'municipio' => 'San Martín', 'referidos' => 47],
                    ['departamento' => 'Meta', 'municipio' => 'Granada', 'referidos' => 4],
                ])
                ->where('datos.barrios', [['nombre' => 'El Prado', 'referidos' => 40, 'lideres' => 2]])
                ->where('datos.veredas', [['nombre' => 'Altamira', 'referidos' => 7, 'lideres' => 1]])
                ->where('datos.casco', 40));

        ingresarComo(adminAlmacen())->get(route('almacen.mapa', ['insumo' => $gorras->id]))
            ->assertInertia(fn (Assert $p) => $p->where('insumo', $gorras->id)->where('datos.total', 10)
                ->where('datos.barrios', [['nombre' => 'El Prado', 'referidos' => 10, 'lideres' => 1]]));
    });

    it('solo el administrador lo ve; el almacenista no (403)', function (string $rol, int $estado) {
        sanMartin();

        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('almacen.mapa'))->assertStatus($estado);
    })->with([
        'admin' => ['admin', 200],
        'almacenista' => ['almacenista', 403],
        'coordinador' => ['coordinador', 403],
    ]);
});
