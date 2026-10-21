<?php

declare(strict_types=1);

use App\Actions\Almacen\RegistrarMovimiento;
use App\Enums\PersonaAlmacen;
use App\Enums\TipoMovimiento;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\Usuario;
use App\Support\Almacen\PersonaEnAlmacen;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

/** Entrega o devolución registrada a nombre de un usuario (encontrado por su cédula). */
function movimientoDeUsuario(Usuario $usuario, TipoMovimiento $tipo, Insumo $insumo, int $cantidad): MovimientoAlmacen
{
    return app(RegistrarMovimiento::class)->handle(
        Usuario::factory()->almacenista()->create(),
        $tipo,
        ['fecha' => '2026-10-10', 'acta' => null, 'nota' => null, 'lineas' => [['insumo_id' => $insumo->id, 'cantidad' => $cantidad]]],
        new PersonaEnAlmacen(PersonaAlmacen::Usuario, (string) $usuario->cedula, $usuario->nombre, usuarioId: $usuario->id),
    );
}

describe('RF-ALM-09 Mis insumos', function () {
    it('aparece en el menú del coordinador o líder solo cuando tiene una entrega a su nombre', function (string $rol) {
        $usuario = Usuario::factory()->{$rol}()->create(['cedula' => '1234']);
        $caso = ingresarComo($usuario);

        $caso->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p->where('menu', fn (Collection $menu) => ! $menu->contains('id', 'misinsumos')));
        $caso->get(route('insumos.mios'))->assertForbidden();

        movimientoDeUsuario($usuario, TipoMovimiento::Entrega, Insumo::factory()->conExistencia(10)->create(), 3);

        $caso->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p->where('menu', fn (Collection $menu) => $menu->contains(fn ($e) => $e['id'] === 'misinsumos' && $e['titulo'] === 'Mis insumos' && $e['href'] === '/mis-insumos')));
        $caso->get(route('insumos.mios'))->assertOk();
    })->with(['coordinador', 'lider']);

    it('muestra lo que tiene en su poder y sus entregas y devoluciones, sin las de otros', function () {
        $lider = Usuario::factory()->lider()->create(['cedula' => '1234']);
        $otro = Usuario::factory()->lider()->create(['cedula' => '5678']);
        $afiches = Insumo::factory()->conExistencia(100)->create(['nombre' => 'Afiches']);
        $entrega = movimientoDeUsuario($lider, TipoMovimiento::Entrega, $afiches, 30);
        movimientoDeUsuario($lider, TipoMovimiento::Devolucion, $afiches, 10);
        movimientoDeUsuario($otro, TipoMovimiento::Entrega, $afiches, 5);

        ingresarComo($lider)->get(route('insumos.mios'))
            ->assertInertia(fn (Assert $p) => $p->component('MisInsumos/Index')
                ->where('en_su_poder', [['insumo' => 'Afiches', 'unidad' => 'unidades', 'cantidad' => 20]])
                ->has('movimientos.data', 2)
                ->where('movimientos.data.1.id', $entrega->id)
                ->where('movimientos.data.1.confirmado_en', null));
    });

    it('confirma una entrega suya una sola vez y lo audita', function () {
        $lider = Usuario::factory()->lider()->create(['cedula' => '1234']);
        $entrega = movimientoDeUsuario($lider, TipoMovimiento::Entrega, Insumo::factory()->conExistencia(10)->create(), 3);

        ingresarComo($lider)->from(route('insumos.mios'))->post(route('insumos.confirmar', $entrega))
            ->assertRedirect(route('insumos.mios'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Entrega confirmada']);
        ingresarComo($lider)->post(route('insumos.confirmar', $entrega))->assertNotFound();

        expect($entrega->fresh()?->confirmado_en)->not->toBeNull()
            ->and(detallesDeAuditoria('almacen_recibido'))->toBe(["Entrega {$entrega->id}"]);
    });

    it('no confirma entregas ajenas, anuladas ni devoluciones (no encontrado)', function () {
        $lider = Usuario::factory()->lider()->create(['cedula' => '1234']);
        $otro = Usuario::factory()->lider()->create(['cedula' => '5678']);
        $afiches = Insumo::factory()->conExistencia(100)->create();
        movimientoDeUsuario($lider, TipoMovimiento::Entrega, $afiches, 10);
        $ajena = movimientoDeUsuario($otro, TipoMovimiento::Entrega, $afiches, 1);
        $anulada = movimientoDeUsuario($lider, TipoMovimiento::Entrega, $afiches, 1);
        $anulada->forceFill(['anulado_en' => now(), 'motivo_anulacion' => 'Prueba anulada'])->save();
        $devolucion = movimientoDeUsuario($lider, TipoMovimiento::Devolucion, $afiches, 1);

        foreach ([$ajena, $anulada, $devolucion] as $movimiento) {
            ingresarComo($lider)->post(route('insumos.confirmar', $movimiento))->assertNotFound();
        }

        expect(MovimientoAlmacen::query()->whereNotNull('confirmado_en')->exists())->toBeFalse();
    });

    it('el almacén ve la confirmación en Movimientos', function () {
        $lider = Usuario::factory()->lider()->create(['cedula' => '1234']);
        $entrega = movimientoDeUsuario($lider, TipoMovimiento::Entrega, Insumo::factory()->conExistencia(10)->create(), 3);
        ingresarComo($lider)->post(route('insumos.confirmar', $entrega));

        ingresarComo(adminAlmacen())->get(route('almacen.movimientos.index'))
            ->assertInertia(fn (Assert $p) => $p->where('movimientos.data.0.confirmado_en', now('America/Bogota')->toDateString()));
    });

    it('el admin, el almacenista y el encuestador no tienen Mis insumos (403)', function (string $rol) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('insumos.mios'))->assertForbidden();
    })->with(['admin', 'almacenista', 'encuestador']);
});
