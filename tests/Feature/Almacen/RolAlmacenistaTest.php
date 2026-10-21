<?php

declare(strict_types=1);

use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

describe('RF-ALM-01 Rol almacenista', function () {
    it('el admin lo crea con código ALM, sin coordinador y con su ficha (2026-10-21)', function () {
        $coordinador = Usuario::factory()->coordinador()->create();

        ingresarComo(adminAlmacen())->from(route('usuarios.index'))
            ->post(route('usuarios.store'), ['rol' => 'almacenista', 'nombre' => 'Bodega Central', 'coordinador_id' => $coordinador->id, ...fichaNueva(['cedula' => '7.654.321'])])
            ->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Bodega Central')->sole()->only(['codigo', 'usuario', 'coordinador_id', 'cedula']))
            ->toBe(['codigo' => 'ALM-001', 'usuario' => 'ALM-001', 'coordinador_id' => null, 'cedula' => '7654321']);
    });

    it('solo el admin lo ve en Usuarios, después de los encuestadores, y lo filtra por rol', function () {
        $admin = adminAlmacen();
        $coordinador = Usuario::factory()->coordinador()->create();
        $almacenista = Usuario::factory()->almacenista()->create(['codigo' => 'ALM-001']);
        Usuario::factory()->encuestador()->create(['codigo' => 'E-001']);

        ingresarComo($admin)->get(route('usuarios.index'))
            ->assertInertia(fn (Assert $p) => $p->where('filas', fn (Collection $filas) => $filas->pluck('codigo')->take(-2)->values()->all() === ['E-001', 'ALM-001']));
        ingresarComo($admin)->get(route('usuarios.index', ['rol' => 'almacenista']))
            ->assertInertia(fn (Assert $p) => $p->has('filas', 1)->where('filas.0.id', $almacenista->id)->where('siguiente.almacenista', 'ALM-002'));
        ingresarComo($coordinador)->get(route('usuarios.index'))
            ->assertInertia(fn (Assert $p) => $p->where('filas', fn (Collection $filas) => ! $filas->contains('id', $almacenista->id)));
    });

    it('quien tiene registros a su nombre no pasa a almacenista, salvo con el soporte', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->create(['lider_id' => $lider->id]);

        editarRolDe(adminAlmacen(), $lider, ['rol' => 'almacenista'])
            ->assertSessionHasErrors(['rol' => 'Este usuario tiene registros a su nombre; no puede ser almacenista.']);
        editarRolDe(Usuario::factory()->soporte()->create(), $lider, ['rol' => 'almacenista'])->assertSessionHasNoErrors();

        expect($lider->fresh()?->rol->value)->toBe('almacenista');
    });

    it('un coordinador que pasa a almacenista libera a sus líderes', function () {
        $coordinador = Usuario::factory()->coordinador()->create();
        $lider = Usuario::factory()->lider($coordinador)->create();

        editarRolDe(adminAlmacen(), $coordinador, ['rol' => 'almacenista'])->assertSessionHasNoErrors();

        expect($lider->fresh()?->coordinador_id)->toBeNull();
    });

    it('no sale como líder en los filtros de registros y del mapa', function () {
        sanMartin();
        $almacenista = Usuario::factory()->almacenista()->create();

        ingresarComo(adminAlmacen())->get(route('mapa.index'))
            ->assertInertia(fn (Assert $p) => $p->where('lideres', fn (Collection $lideres) => ! $lideres->contains('id', $almacenista->id)));
        ingresarComo(adminAlmacen())->followingRedirects()->get(route('referidos.index'))
            ->assertInertia(fn (Assert $p) => $p->where('catalogos.lideres', fn (Collection $lideres) => ! $lideres->contains('id', $almacenista->id)));
    });

    it('el almacenista tiene la capacidad operar-almacen y nada de los demás roles', function () {
        ingresarComo(Usuario::factory()->almacenista()->create())->get(route('almacen.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('auth.can', [
                'registrar' => false, 'supervisar' => false, 'administrar' => false,
                'reportar-e14' => false, 'encuestar' => false, 'operar-almacen' => true, 'ver-todo' => false, 'solo-lectura' => false,
            ]));
    });
});
