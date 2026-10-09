<?php

declare(strict_types=1);

use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

describe('RF-CTA-01 Mi cuenta', function () {
    it('la ven los cuatro roles', function (string $rol) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('cuenta'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Cuenta/Show'));
    })->with(['admin', 'coordinador', 'lider', 'testigo']);

    it('el invitado va al ingreso', function () {
        get(route('cuenta'))->assertRedirect(route('login'));
    });

    it('con la contraseña temporal pendiente lleva a cambiarla', function () {
        ingresarComo(Usuario::factory()->testigo()->conClaveTemporal()->create())->get(route('cuenta'))
            ->assertRedirect(route('clave.edit'));
    });

    it('auth.user trae la etiqueta del rol', function (string $rol, string $etiqueta) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('auth.user.rol_etiqueta', $etiqueta));
    })->with([
        ['admin', 'Administrador'],
        ['coordinador', 'Coordinador'],
        ['lider', 'Líder'],
        ['testigo', 'Testigo'],
    ]);

    it('no consulta el coordinador de quien no tiene', function () {
        $admin = Usuario::factory()->admin()->create();
        DB::enableQueryLog();

        ingresarComo($admin)->get(route('cuenta'))->assertOk();

        $consultasDeUsuarios = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $sql) => str_contains($sql, 'from "usuarios"'))
            ->values()->all();

        expect($consultasDeUsuarios)->toBe([]);
    });
});

describe('RF-AUT-05 Cambiar la contraseña desde Mi cuenta', function () {
    it('con éxito vuelve a Mi cuenta con el aviso', function () {
        $u = Usuario::factory()->create();

        ingresarComo($u)->from(route('cuenta'))->put(route('clave.update'), [
            'current_password' => UsuarioFactory::CLAVE,
            'password' => 'Nueva2026x',
            'password_confirmation' => 'Nueva2026x',
        ])->assertRedirect(route('cuenta'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Contraseña actualizada.']);
    });

    it('con la contraseña actual errada vuelve con el error en ese campo y sin aviso', function () {
        $u = Usuario::factory()->create();

        ingresarComo($u)->from(route('cuenta'))->put(route('clave.update'), [
            'current_password' => 'otra-cosa-1',
            'password' => 'Nueva2026x',
            'password_confirmation' => 'Nueva2026x',
        ])->assertRedirect(route('cuenta'))
            ->assertSessionHasErrors('current_password')
            ->assertInertiaFlashMissing('toast');
    });
});
