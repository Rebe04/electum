<?php

declare(strict_types=1);

use App\Models\Insumo;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function guardarInsumo(array $datos, ?Insumo $insumo = null, ?Usuario $como = null): TestResponse
{
    $caso = ingresarComo($como ?? adminAlmacen())->from(route('almacen.insumos.index'));

    return $insumo === null
        ? $caso->post(route('almacen.insumos.store'), $datos)
        : $caso->put(route('almacen.insumos.update', $insumo), $datos);
}

describe('RF-ALM-03 Insumos', function () {
    it('el admin crea un insumo, con "unidades" si no dice la unidad, y lo audita', function () {
        guardarInsumo(['nombre' => '  Afiches   grandes ', 'unidad' => '', 'minimo_alerta' => 50])
            ->assertRedirect(route('almacen.insumos.index'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Insumo creado']);

        expect(Insumo::query()->sole()->only(['nombre', 'unidad', 'minimo_alerta', 'existencia', 'activo']))
            ->toBe(['nombre' => 'Afiches grandes', 'unidad' => 'unidades', 'minimo_alerta' => 50, 'existencia' => 0, 'activo' => true])
            ->and(detallesDeAuditoria('insumo_creado'))->toBe(['Afiches grandes']);
    });

    it('valida nombre, unidad y mínimo, y que el nombre no se repita sin distinguir mayúsculas', function () {
        Insumo::factory()->create(['nombre' => 'Gorras']);

        guardarInsumo(['nombre' => 'GORRAS', 'unidad' => 'cajas', 'minimo_alerta' => 0])
            ->assertSessionHasErrors(['nombre' => 'Ya existe un insumo con ese nombre.']);
        guardarInsumo(['nombre' => 'A', 'unidad' => 'c', 'minimo_alerta' => 100001])
            ->assertSessionHasErrors(['nombre', 'unidad', 'minimo_alerta']);
        guardarInsumo(['nombre' => str_repeat('a', 61), 'unidad' => 'cajas', 'minimo_alerta' => -1])
            ->assertSessionHasErrors(['nombre', 'minimo_alerta']);

        expect(Insumo::query()->count())->toBe(1);
    });

    it('al editar cambia nombre, unidad, mínimo y estado, nunca la existencia, y audita los cambios', function () {
        $insumo = Insumo::factory()->conExistencia(30)->create(['nombre' => 'Pendones', 'unidad' => 'unidades', 'minimo_alerta' => 5]);

        guardarInsumo(['nombre' => 'Pendones', 'unidad' => 'rollos', 'minimo_alerta' => 10, 'activo' => false, 'existencia' => 999], $insumo)
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Insumo actualizado']);
        guardarInsumo(['nombre' => 'pendones', 'unidad' => 'rollos', 'minimo_alerta' => 10, 'activo' => false], $insumo)
            ->assertSessionHasNoErrors();

        expect($insumo->fresh()?->only(['nombre', 'unidad', 'minimo_alerta', 'activo', 'existencia']))
            ->toBe(['nombre' => 'pendones', 'unidad' => 'rollos', 'minimo_alerta' => 10, 'activo' => false, 'existencia' => 30])
            ->and(detallesDeAuditoria('insumo_editado'))->toBe([
                'Pendones: unidad: unidades → rollos; mínimo: 5 → 10; estado: activo → inactivo',
                'Pendones: nombre: Pendones → pendones',
            ]);
    });

    it('lista todos los insumos, también los inactivos', function () {
        Insumo::factory()->create(['nombre' => 'Volantes']);
        Insumo::factory()->inactivo()->create(['nombre' => 'Banderas']);

        ingresarComo(adminAlmacen())->get(route('almacen.insumos.index'))
            ->assertInertia(fn (Assert $p) => $p->component('Almacen/Insumos')
                ->where('insumos.0.nombre', 'Volantes')
                ->where('insumos.1.nombre', 'Banderas')
                ->where('insumos.1.activo', false));
    });

    it('el almacenista y los demás roles no manejan los insumos (403)', function (string $rol) {
        $como = Usuario::factory()->{$rol}()->create();

        guardarInsumo(['nombre' => 'Gorras', 'unidad' => 'unidades', 'minimo_alerta' => 0], null, $como)->assertForbidden();
        ingresarComo($como)->get(route('almacen.insumos.index'))->assertForbidden();

        expect(Insumo::query()->exists())->toBeFalse();
    })->with(['almacenista', 'coordinador', 'lider']);

    it('el soporte los maneja como el administrador', function () {
        guardarInsumo(['nombre' => 'Gorras', 'unidad' => 'unidades', 'minimo_alerta' => 0], null, Usuario::factory()->soporte()->create())
            ->assertSessionHasNoErrors();

        expect(Insumo::query()->count())->toBe(1);
    });

    it('la base no admite existencias negativas', function () {
        Insumo::factory()->create()->forceFill(['existencia' => -1])->save();
    })->throws(QueryException::class);

    it('la base no admite nombres repetidos sin distinguir mayúsculas', function () {
        Insumo::factory()->create(['nombre' => 'Gorras']);
        Insumo::factory()->create(['nombre' => 'gorras']);
    })->throws(QueryException::class);
});
