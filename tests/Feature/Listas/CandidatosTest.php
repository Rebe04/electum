<?php

declare(strict_types=1);

use App\Models\Candidato;
use App\Models\ReporteMesa;
use App\Models\ReporteVoto;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Inertia\Testing\AssertableInertia as Assert;

function votosPara(Candidato $candidato, int $votos = 10): void
{
    ReporteVoto::query()->create([
        'reporte_id' => ReporteMesa::factory()->create()->id,
        'candidato_id' => $candidato->id,
        'votos' => $votos,
    ]);
}

/** @return list<string> */
function candidatosEnOrden(): array
{
    return array_values(Candidato::query()->orderBy('orden')->orderBy('id')->get()
        ->map(fn (Candidato $c): string => $c->nombre)->all());
}

describe('RF-LIS-06 Listar candidatos', function () {
    it('el admin ve todos, también los inactivos, en el orden del tarjetón y con sus usos', function () {
        sanMartin();
        $b = Candidato::factory()->create(['nombre' => 'Lista B', 'orden' => 2]);
        $a = Candidato::factory()->create(['nombre' => 'Lista A', 'orden' => 1, 'activo' => false]);
        votosPara($b);
        votosPara($b);

        ingresarComo(Usuario::factory()->admin()->create())->get(route('listas.index'))
            ->assertInertia(fn (Assert $p) => $p->component('Listas/Index')->where('candidatos', [
                ['id' => $a->id, 'nombre' => 'Lista A', 'activo' => false, 'usos' => 0],
                ['id' => $b->id, 'nombre' => 'Lista B', 'activo' => true, 'usos' => 2],
            ]));
    });

    it('los nombres son únicos sin distinguir mayúsculas en la base', function () {
        Candidato::factory()->create(['nombre' => 'Lista A']);

        Candidato::factory()->create(['nombre' => 'lista a']);
    })->throws(UniqueConstraintViolationException::class);
});

describe('RF-LIS-06 Agregar candidatos', function () {
    it('agrega al final en orden consecutivo, une repetidos y cuenta los que ya existían', function () {
        Candidato::factory()->create(['nombre' => 'Lista A', 'orden' => 7]);
        $admin = Usuario::factory()->admin()->create();

        ingresarComo($admin)
            ->post(route('candidatos.store'), ['nombres' => "Lista B\n\n  lista   b \nLISTA A\nVoto Azul"])
            ->assertRedirect()
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '2 agregado(s), 1 ya existían']);

        expect(Candidato::query()->orderBy('orden')->get(['nombre', 'orden'])->toArray())->toBe([
            ['nombre' => 'Lista A', 'orden' => 7],
            ['nombre' => 'Lista B', 'orden' => 8],
            ['nombre' => 'Voto Azul', 'orden' => 9],
        ])
            ->and(detallesDeAuditoria('candidatos_agregados'))->toBe(['2 nuevos']);
    });

    it('el primero empieza en 1', function () {
        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('candidatos.store'), ['nombres' => 'Lista A'])
            ->assertSessionHasNoErrors();

        expect(Candidato::query()->sole()->orden)->toBe(1);
    });

    it('exige al menos un candidato', function () {
        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('candidatos.store'), ['nombres' => " \n "])
            ->assertSessionHasErrors(['nombres' => 'Escriba al menos un candidato o lista (uno por línea).']);
    });

    it('rechaza nombres de más de 100 caracteres', function () {
        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('candidatos.store'), ['nombres' => str_repeat('a', 101)])
            ->assertSessionHasErrors('nombres');

        expect(Candidato::query()->count())->toBe(0);
    });

    it('solo agrega el admin', function (string $rol) {
        ingresarComo(Usuario::factory()->{$rol}()->create())
            ->post(route('candidatos.store'), ['nombres' => 'Lista A'])
            ->assertForbidden();
    })->with(['coordinador', 'lider', 'testigo']);
});

describe('RF-LIS-06 Editar candidatos', function () {
    it('renombra y audita', function () {
        $candidato = Candidato::factory()->create(['nombre' => 'Lista A']);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('candidatos.update', $candidato), ['nombre' => ' Lista  Azul '])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Cambios guardados']);

        expect($candidato->refresh()->nombre)->toBe('Lista Azul')
            ->and(detallesDeAuditoria('candidato_editado'))->toBe(['"Lista A" → "Lista Azul"']);
    });

    it('no repite un nombre sin distinguir mayúsculas', function () {
        Candidato::factory()->create(['nombre' => 'Lista A']);
        $candidato = Candidato::factory()->create(['nombre' => 'Lista B']);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('candidatos.update', $candidato), ['nombre' => 'LISTA A'])
            ->assertSessionHasErrors('nombre');

        expect($candidato->refresh()->nombre)->toBe('Lista B');
    });

    it('desactiva y activa', function () {
        $candidato = Candidato::factory()->create(['nombre' => 'Lista A']);
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->put(route('candidatos.update', $candidato), ['activo' => false])->assertSessionHasNoErrors();
        $sesion->put(route('candidatos.update', $candidato), ['activo' => true])->assertSessionHasNoErrors();

        expect(detallesDeAuditoria('candidato_editado'))->toBe(['"Lista A" desactivado', '"Lista A" activado']);
    });

    it('sube y baja intercambiando el orden con el vecino, con una sola auditoría por movimiento', function () {
        Candidato::factory()->create(['nombre' => 'Lista A', 'orden' => 1]);
        $b = Candidato::factory()->create(['nombre' => 'Lista B', 'orden' => 2]);
        Candidato::factory()->create(['nombre' => 'Lista C', 'orden' => 3]);
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->put(route('candidatos.update', $b), ['mover' => 'arriba'])->assertSessionHasNoErrors();
        expect(candidatosEnOrden())->toBe(['Lista B', 'Lista A', 'Lista C']);

        $sesion->put(route('candidatos.update', $b), ['mover' => 'abajo'])->assertSessionHasNoErrors();
        $sesion->put(route('candidatos.update', $b), ['mover' => 'abajo'])->assertSessionHasNoErrors();
        expect(candidatosEnOrden())->toBe(['Lista A', 'Lista C', 'Lista B'])
            ->and(detallesDeAuditoria('candidato_editado'))->toBe(['"Lista B" subido', '"Lista B" bajado', '"Lista B" bajado']);
    });

    it('en los extremos no se mueve ni audita', function () {
        $a = Candidato::factory()->create(['nombre' => 'Lista A', 'orden' => 1]);
        $b = Candidato::factory()->create(['nombre' => 'Lista B', 'orden' => 2]);
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->put(route('candidatos.update', $a), ['mover' => 'arriba'])->assertSessionHasNoErrors();
        $sesion->put(route('candidatos.update', $b), ['mover' => 'abajo'])->assertSessionHasNoErrors();

        expect(candidatosEnOrden())->toBe(['Lista A', 'Lista B'])
            ->and(detallesDeAuditoria('candidato_editado'))->toBe([]);
    });

    it('se mueve aunque varios compartan el mismo orden', function () {
        Candidato::factory()->create(['nombre' => 'Lista A', 'orden' => 0]);
        $b = Candidato::factory()->create(['nombre' => 'Lista B', 'orden' => 0]);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('candidatos.update', $b), ['mover' => 'arriba'])
            ->assertSessionHasNoErrors();

        expect(candidatosEnOrden())->toBe(['Lista B', 'Lista A'])
            ->and(detallesDeAuditoria('candidato_editado'))->toBe(['"Lista B" subido']);
    });

    it('mover no se combina con otros cambios', function () {
        $candidato = Candidato::factory()->create(['nombre' => 'Lista A', 'orden' => 2]);
        Candidato::factory()->create(['nombre' => 'Lista B', 'orden' => 1]);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('candidatos.update', $candidato), ['mover' => 'arriba', 'nombre' => 'Lista Azul'])
            ->assertSessionHasErrors('mover');

        expect($candidato->refresh()->nombre)->toBe('Lista A')
            ->and(candidatosEnOrden())->toBe(['Lista B', 'Lista A'])
            ->and(detallesDeAuditoria('candidato_editado'))->toBe([]);
    });

    it('mover solo acepta arriba o abajo', function () {
        $candidato = Candidato::factory()->create();

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('candidatos.update', $candidato), ['mover' => 'primero'])
            ->assertSessionHasErrors('mover');
    });

    it('un candidato inexistente es 404', function () {
        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('candidatos.update', 999999), ['nombre' => 'Lista A'])
            ->assertNotFound();
    });

    it('solo edita el admin', function (string $rol) {
        $candidato = Candidato::factory()->create(['nombre' => 'Lista A']);

        ingresarComo(Usuario::factory()->{$rol}()->create())
            ->put(route('candidatos.update', $candidato), ['nombre' => 'Otra'])
            ->assertForbidden();
    })->with(['coordinador', 'lider', 'testigo']);
});

describe('RF-LIS-06 Eliminar candidatos', function () {
    it('elimina un candidato sin votos y lo audita', function () {
        $candidato = Candidato::factory()->create(['nombre' => 'Lista A']);

        ingresarComo(Usuario::factory()->admin()->create())
            ->delete(route('candidatos.destroy', $candidato))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '"Lista A" eliminado']);

        expect(Candidato::query()->count())->toBe(0)
            ->and(detallesDeAuditoria('candidato_eliminado'))->toBe(['"Lista A"']);
    });

    it('con votos reportados no se elimina y aconseja desactivarlo', function () {
        $candidato = Candidato::factory()->create(['nombre' => 'Lista A']);
        votosPara($candidato);

        ingresarComo(Usuario::factory()->admin()->create())
            ->delete(route('candidatos.destroy', $candidato))
            ->assertSessionHasErrors(['nombre' => '"Lista A" está en uso: desactívelo para que no aparezca más.']);

        expect($candidato->refresh()->activo)->toBeTrue()
            ->and(detallesDeAuditoria('candidato_eliminado'))->toBe([]);
    });

    it('un candidato inexistente es 404', function () {
        ingresarComo(Usuario::factory()->admin()->create())->delete(route('candidatos.destroy', 999999))->assertNotFound();
    });

    it('solo elimina el admin', function (string $rol) {
        $candidato = Candidato::factory()->create();

        ingresarComo(Usuario::factory()->{$rol}()->create())->delete(route('candidatos.destroy', $candidato))->assertForbidden();

        expect(Candidato::query()->count())->toBe(1);
    })->with(['coordinador', 'lider', 'testigo']);
});
