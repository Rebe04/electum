<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Barrio;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\ReporteMesa;
use App\Models\Responsabilidad;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

describe('RF-LIS-01 Listar', function () {
    it('el admin ve los tres catálogos con sus usos', function () {
        $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id, 'mesas' => 6]);
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);
        $responsabilidad = Responsabilidad::factory()->create(['nombre' => 'Testigo de mesa']);

        Referido::factory()->count(2)->create(['municipio_id' => sanMartin()->id, 'puesto_id' => $puesto->id, 'barrio_id' => $barrio->id]);
        Referido::factory()->descartado()->create(['municipio_id' => sanMartin()->id, 'puesto_id' => $puesto->id, 'barrio_id' => $barrio->id]);
        Testigo::factory()->create(['puesto_id' => $puesto->id, 'responsabilidad_id' => $responsabilidad->id]);
        Testigo::factory()->retirado()->create(['puesto_id' => $puesto->id, 'responsabilidad_id' => $responsabilidad->id]);

        ingresarComo(Usuario::factory()->admin()->create())->get(route('listas.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Listas/Index')
                ->has('puestos', 1)
                ->where('puestos.0', [
                    'id' => $puesto->id,
                    'nombre' => 'Colegio Central',
                    'activo' => true,
                    'municipio_id' => sanMartin()->id,
                    'municipio' => 'San Martín (Meta)',
                    'mesas' => 6,
                    'usos' => 2,
                    'testigos' => 1,
                ])
                ->where('barrios', [['id' => $barrio->id, 'nombre' => 'Centro', 'activo' => true, 'municipio_id' => sanMartin()->id, 'municipio' => 'San Martín (Meta)', 'usos' => 2]])
                ->where('responsabilidades', [['id' => $responsabilidad->id, 'nombre' => 'Testigo de mesa', 'activo' => true, 'testigos' => 1]])
                ->where('municipio_predeterminado', sanMartin()->id)
                ->where('municipios', /** @param Collection<int, array<string, mixed>> $municipios */ fn (Collection $municipios): bool => $municipios->contains(
                    fn (array $m): bool => $m === ['id' => sanMartin()->id, 'departamento' => 'Meta', 'nombre' => 'San Martín'],
                )));
    });

    it('ordena los puestos y los barrios por municipio y nombre, y los demás catálogos por nombre', function () {
        Puesto::factory()->create(['nombre' => 'Escuela Norte', 'municipio_id' => sanMartin()->id]);
        Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id]);
        Puesto::factory()->create(['nombre' => 'Escuela Norte', 'municipio_id' => granada()->id]);
        Barrio::factory()->create(['nombre' => 'La Esperanza']);
        Barrio::factory()->create(['nombre' => 'Centro']);
        Barrio::factory()->de(granada())->create(['nombre' => 'Zona Rosa']);

        ingresarComo(Usuario::factory()->admin()->create())->get(route('listas.index'))
            ->assertInertia(fn (Assert $p) => $p
                ->where('puestos.0.municipio', 'Granada (Meta)')
                ->where('puestos.1.nombre', 'Colegio Central')
                ->where('puestos.2.nombre', 'Escuela Norte')
                ->where('barrios.0.nombre', 'Zona Rosa')
                ->where('barrios.1.nombre', 'Centro')
                ->where('barrios.2.nombre', 'La Esperanza'));
    });

    it('solo la ve el admin', function (string $rol) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('listas.index'))->assertForbidden();
    })->with(['coordinador', 'lider', 'testigo']);
});

describe('RF-LIS-02 Agregar en bloque', function () {
    it('cumple el escenario L', function () {
        $admin = Usuario::factory()->admin()->create();
        $sesion = ingresarComo($admin);

        $sesion->post(route('puestos.store'), [
            'municipio_id' => sanMartin()->id,
            'nombres' => "Colegio Central\nEscuela Norte\n\n  colegio   central \nInstituto Sur",
        ])->assertRedirect()->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '3 agregado(s)']);

        $sesion->post(route('puestos.store'), [
            'municipio_id' => sanMartin()->id,
            'nombres' => "Escuela Norte\nColiseo",
        ])->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '1 agregado(s), 1 ya existían']);

        $sesion->post(route('puestos.store'), ['municipio_id' => granada()->id, 'nombres' => 'Escuela Norte'])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '1 agregado(s)']);

        $sesion->post(route('barrios.store'), ['nombres' => "Centro\nLa Esperanza\nCENTRO"])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '2 agregado(s)']);

        expect(Puesto::query()->where('municipio_id', sanMartin()->id)->orderBy('id')->pluck('nombre')->all())
            ->toBe(['Colegio Central', 'Escuela Norte', 'Instituto Sur', 'Coliseo'])
            ->and(Puesto::query()->where('municipio_id', granada()->id)->pluck('nombre')->all())->toBe(['Escuela Norte'])
            ->and(Barrio::query()->orderBy('id')->pluck('nombre')->all())->toBe(['Centro', 'La Esperanza'])
            ->and(detallesDeAuditoria('lista_agregada'))->toBe([
                'puestos: 3 nuevos', 'puestos: 1 nuevos', 'puestos: 1 nuevos', 'barrios: 2 nuevos',
            ])
            ->and(Auditoria::query()->where('accion', 'lista_agregada')->pluck('usuario_id')->unique()->values()->all())->toBe([$admin->id]);
    });

    it('agrega responsabilidades', function () {
        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('responsabilidades.store'), ['nombres' => "Testigo de mesa\nTestigo suplente"])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '2 agregado(s)']);

        expect(Responsabilidad::query()->orderBy('id')->pluck('nombre')->all())->toBe(['Testigo de mesa', 'Testigo suplente']);
    });

    it('sin municipio, los puestos quedan en el municipio predeterminado (RN-13)', function () {
        sanMartin();

        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('puestos.store'), ['nombres' => 'Colegio Central'])
            ->assertSessionHasNoErrors();

        expect(Puesto::query()->sole()->municipio_id)->toBe(sanMartin()->id);
    });

    it('con el municipio enviado vacío no usa el predeterminado: lo pide', function () {
        sanMartin();

        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('puestos.store'), ['municipio_id' => '', 'nombres' => 'Colegio Central'])
            ->assertSessionHasErrors('municipio_id');

        expect(Puesto::query()->count())->toBe(0);
    });

    it('los barrios van al municipio elegido o, sin municipio, al predeterminado; un nombre se repite solo en otro municipio', function () {
        sanMartin();
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->post(route('barrios.store'), ['nombres' => "Centro\nLa Esperanza"])->assertSessionHasNoErrors();
        $sesion->post(route('barrios.store'), ['municipio_id' => granada()->id, 'nombres' => "centro\nEl Bosque"])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '2 agregado(s)']);
        $sesion->post(route('barrios.store'), ['municipio_id' => granada()->id, 'nombres' => 'CENTRO'])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '0 agregado(s), 1 ya existían']);

        expect(Barrio::query()->where('municipio_id', sanMartin()->id)->orderBy('id')->pluck('nombre')->all())->toBe(['Centro', 'La Esperanza'])
            ->and(Barrio::query()->where('municipio_id', granada()->id)->orderBy('id')->pluck('nombre')->all())->toBe(['centro', 'El Bosque']);
    });

    it('con el municipio de los barrios enviado vacío lo pide', function () {
        sanMartin();

        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('barrios.store'), ['municipio_id' => '', 'nombres' => 'Centro'])
            ->assertSessionHasErrors('municipio_id');

        expect(Barrio::query()->count())->toBe(0);
    });

    it('rechaza un municipio inexistente', function () {
        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('puestos.store'), ['municipio_id' => 999999, 'nombres' => 'Colegio Central'])
            ->assertSessionHasErrors('municipio_id');

        expect(Puesto::query()->count())->toBe(0);
    });

    it('exige al menos un nombre', function (string $texto) {
        sanMartin();
        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('barrios.store'), ['nombres' => $texto])
            ->assertSessionHasErrors(['nombres' => 'Escriba al menos un nombre (uno por línea).']);
    })->with(['', "  \n \n"]);

    it('rechaza nombres de más de 100 caracteres', function () {
        sanMartin();
        $largo = str_repeat('a', 101);

        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('barrios.store'), ['nombres' => "Centro\n{$largo}"])
            ->assertSessionHasErrors('nombres');

        expect(Barrio::query()->count())->toBe(0);
    });

    it('solo agrega el admin', function (string $rol, string $ruta) {
        ingresarComo(Usuario::factory()->{$rol}()->create())
            ->post(route($ruta), ['nombres' => 'Centro'])
            ->assertForbidden();
    })->with(['coordinador', 'lider', 'testigo'])->with(['puestos.store', 'barrios.store', 'responsabilidades.store']);
});

describe('RF-LIS-03 Editar', function () {
    it('renombra y audita el cambio', function () {
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('barrios.update', $barrio), ['nombre' => '  Centro   Histórico '])
            ->assertRedirect()
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Cambios guardados']);

        expect($barrio->refresh()->nombre)->toBe('Centro Histórico')
            ->and(detallesDeAuditoria('lista_editada'))->toBe(['barrios "Centro" → "Centro Histórico"']);
    });

    it('desactiva y activa', function () {
        $responsabilidad = Responsabilidad::factory()->create(['nombre' => 'Testigo suplente']);
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->put(route('responsabilidades.update', $responsabilidad), ['activo' => false])->assertSessionHasNoErrors();
        expect($responsabilidad->refresh()->activo)->toBeFalse();

        $sesion->put(route('responsabilidades.update', $responsabilidad), ['activo' => true])->assertSessionHasNoErrors();
        expect($responsabilidad->refresh()->activo)->toBeTrue()
            ->and(detallesDeAuditoria('lista_editada'))->toBe([
                'responsabilidades "Testigo suplente" desactivado',
                'responsabilidades "Testigo suplente" activado',
            ]);
    });

    it('define y borra las mesas de un puesto', function () {
        $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id, 'mesas' => null]);
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->put(route('puestos.update', $puesto), ['mesas' => '6'])->assertSessionHasNoErrors();
        expect($puesto->refresh()->mesas)->toBe(6);

        $sesion->put(route('puestos.update', $puesto), ['mesas' => ''])->assertSessionHasNoErrors();
        expect($puesto->refresh()->mesas)->toBeNull()
            ->and(detallesDeAuditoria('lista_editada'))->toBe([
                'puestos "Colegio Central" mesas: — → 6',
                'puestos "Colegio Central" mesas: 6 → —',
            ]);
    });

    it('las mesas van de 1 a 500', function (mixed $mesas) {
        $puesto = Puesto::factory()->create(['mesas' => 6]);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('puestos.update', $puesto), ['mesas' => $mesas])
            ->assertSessionHasErrors('mesas');

        expect($puesto->refresh()->mesas)->toBe(6);
    })->with([0, 501, 'seis', 2.5]);

    it('no repite un nombre del mismo catálogo sin distinguir mayúsculas', function () {
        Barrio::factory()->create(['nombre' => 'Centro']);
        $otro = Barrio::factory()->create(['nombre' => 'La Esperanza']);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('barrios.update', $otro), ['nombre' => 'CENTRO'])
            ->assertSessionHasErrors('nombre');

        expect($otro->refresh()->nombre)->toBe('La Esperanza');
    });

    it('un puesto puede llamarse igual que otro de otro municipio, no del mismo', function () {
        Puesto::factory()->create(['nombre' => 'Escuela Norte', 'municipio_id' => granada()->id]);
        Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id]);
        $puesto = Puesto::factory()->create(['nombre' => 'Coliseo', 'municipio_id' => sanMartin()->id]);
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->put(route('puestos.update', $puesto), ['nombre' => 'colegio central'])->assertSessionHasErrors('nombre');
        $sesion->put(route('puestos.update', $puesto), ['nombre' => 'Escuela Norte'])->assertSessionHasNoErrors();

        expect($puesto->refresh()->nombre)->toBe('Escuela Norte');
    });

    it('un barrio puede llamarse igual que otro de otro municipio, no del mismo', function () {
        Barrio::factory()->de(granada())->create(['nombre' => 'El Bosque']);
        Barrio::factory()->create(['nombre' => 'Centro']);
        $barrio = Barrio::factory()->create(['nombre' => 'La Esperanza']);
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->put(route('barrios.update', $barrio), ['nombre' => 'centro'])->assertSessionHasErrors('nombre');
        $sesion->put(route('barrios.update', $barrio), ['nombre' => 'El Bosque'])->assertSessionHasNoErrors();

        expect($barrio->refresh()->nombre)->toBe('El Bosque');
    });

    it('cambiar solo las mayúsculas del propio nombre no choca consigo mismo', function () {
        $barrio = Barrio::factory()->create(['nombre' => 'centro']);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('barrios.update', $barrio), ['nombre' => 'Centro'])
            ->assertSessionHasNoErrors();

        expect($barrio->refresh()->nombre)->toBe('Centro');
    });

    it('el nombre es obligatorio y de hasta 100 caracteres', function (string $nombre) {
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('barrios.update', $barrio), ['nombre' => $nombre])
            ->assertSessionHasErrors('nombre');
    })->with(['', '   ', str_repeat('a', 101)]);

    it('sin cambios no audita', function () {
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);

        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route('barrios.update', $barrio), ['nombre' => 'Centro', 'activo' => true])
            ->assertSessionHasNoErrors();

        expect(detallesDeAuditoria('lista_editada'))->toBe([]);
    });

    it('un elemento inexistente es 404', function (string $ruta) {
        ingresarComo(Usuario::factory()->admin()->create())
            ->put(route($ruta, 999999), ['nombre' => 'Centro'])
            ->assertNotFound();
    })->with(['puestos.update', 'barrios.update', 'responsabilidades.update']);

    it('solo edita el admin', function (string $rol) {
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);

        ingresarComo(Usuario::factory()->{$rol}()->create())
            ->put(route('barrios.update', $barrio), ['nombre' => 'Otro'])
            ->assertForbidden();
    })->with(['coordinador', 'lider', 'testigo']);
});

describe('RF-LIS-04 Eliminar', function () {
    it('elimina lo que no está en uso y lo audita', function () {
        $puesto = Puesto::factory()->create(['nombre' => 'Coliseo', 'municipio_id' => sanMartin()->id]);
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);
        $responsabilidad = Responsabilidad::factory()->create(['nombre' => 'Testigo suplente']);
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->delete(route('puestos.destroy', $puesto))
            ->assertRedirect()
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '"Coliseo" eliminado']);
        $sesion->delete(route('barrios.destroy', $barrio))->assertSessionHasNoErrors();
        $sesion->delete(route('responsabilidades.destroy', $responsabilidad))->assertSessionHasNoErrors();

        expect(Puesto::query()->count() + Barrio::query()->count() + Responsabilidad::query()->count())->toBe(0)
            ->and(detallesDeAuditoria('lista_eliminada'))->toBe([
                'puestos "Coliseo"', 'barrios "Centro"', 'responsabilidades "Testigo suplente"',
            ]);
    });

    it('no elimina un puesto en uso y aconseja desactivarlo', function (Closure $usar) {
        $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id]);
        $usar($puesto);

        ingresarComo(Usuario::factory()->admin()->create())
            ->delete(route('puestos.destroy', $puesto))
            ->assertSessionHasErrors(['nombre' => '"Colegio Central" está en uso: desactívelo para que no aparezca más.']);

        expect($puesto->refresh()->activo)->toBeTrue()
            ->and(detallesDeAuditoria('lista_eliminada'))->toBe([]);
    })->with([
        'referido descartado' => fn (Puesto $p) => Referido::factory()->descartado()->create(['municipio_id' => $p->municipio_id, 'puesto_id' => $p->id]),
        'testigo retirado' => fn (Puesto $p) => Testigo::factory()->retirado()->create(['puesto_id' => $p->id]),
        'ficha de líder' => fn (Puesto $p) => Usuario::factory()->lider()->create(['puesto_id' => $p->id]),
        'reporte E-14' => fn (Puesto $p) => ReporteMesa::factory()->create([
            'testigo_id' => Testigo::factory()->conMesas([1])->create(['puesto_id' => $p->id])->id,
        ]),
    ]);

    it('no elimina un barrio en uso por un referido, una ficha o una consulta', function (Closure $usar) {
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);
        $usar($barrio);

        ingresarComo(Usuario::factory()->admin()->create())
            ->delete(route('barrios.destroy', $barrio))
            ->assertSessionHasErrors('nombre');

        expect(Barrio::query()->whereKey($barrio->id)->exists())->toBeTrue();
    })->with([
        'referido' => fn (Barrio $b) => Referido::factory()->descartado()->create(['barrio_id' => $b->id]),
        'ficha' => fn (Barrio $b) => Usuario::factory()->lider()->create(['barrio_id' => $b->id]),
        'asignación de consulta' => fn (Barrio $b) => ConsultaAsignacion::factory()->create(['barrio_id' => $b->id]),
        'respuesta de consulta anulada' => fn (Barrio $b) => ConsultaRespuesta::factory()->anulada()->create(['barrio_id' => $b->id]),
    ]);

    it('no elimina una responsabilidad asignada a un testigo retirado', function () {
        $responsabilidad = Responsabilidad::factory()->create(['nombre' => 'Testigo de mesa']);
        Testigo::factory()->retirado()->create(['responsabilidad_id' => $responsabilidad->id]);

        ingresarComo(Usuario::factory()->admin()->create())
            ->delete(route('responsabilidades.destroy', $responsabilidad))
            ->assertSessionHasErrors('nombre');

        expect(Responsabilidad::query()->whereKey($responsabilidad->id)->exists())->toBeTrue();
    });

    it('un elemento inexistente es 404', function (string $ruta) {
        ingresarComo(Usuario::factory()->admin()->create())->delete(route($ruta, 999999))->assertNotFound();
    })->with(['puestos.destroy', 'barrios.destroy', 'responsabilidades.destroy']);

    it('solo elimina el admin', function (string $rol) {
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);

        ingresarComo(Usuario::factory()->{$rol}()->create())->delete(route('barrios.destroy', $barrio))->assertForbidden();

        expect(Barrio::query()->whereKey($barrio->id)->exists())->toBeTrue();
    })->with(['coordinador', 'lider', 'testigo']);
});
