<?php

declare(strict_types=1);

use App\Actions\Duplicados\ResolverCruce;
use App\Enums\EstadoReferido;
use App\Events\CruceResuelto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\assertDatabaseHas;

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function resolverCruce(Usuario $como, array $datos): TestResponse
{
    return ingresarComo($como)->from(route('duplicados.index'))->post(route('duplicados.resolver'), $datos);
}

/** El registro de $lider con esa cédula (el activo si tiene uno). */
function registroDe(Usuario $lider, string $cedula = '100'): Referido
{
    return Referido::query()->where('cedula', $cedula)->where('lider_id', $lider->id)->orderBy('estado')->firstOrFail();
}

describe('RF-DUP-02 Resolver cruce', function () {
    it('el administrador resuelve el cruce a favor de un líder y descarta los demás', function () {
        $u = escenarioCruces();
        $conservar = registroDe($u['l2']);

        $respuesta = resolverCruce($u['admin'], ['cedula' => '100', 'conservar_id' => $conservar->id]);

        $respuesta->assertRedirect(route('duplicados.index'))->assertSessionHasNoErrors();
        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Cruce resuelto'])
            ->and($conservar->refresh()->estado)->toBe(EstadoReferido::Activo);

        foreach (['l1', 'l3'] as $lider) {
            $descartado = registroDe($u[$lider]);

            expect($descartado->estado)->toBe(EstadoReferido::Descartado)
                ->and($descartado->motivo_descarte)->toBe('Duplicado resuelto a favor de L-002 - Beto Ruiz');
        }

        // El que ya estaba descartado no cambia.
        expect(registroDe($u['l4'])->motivo_descarte)->toBe('Prueba');
        verCruces($u['admin'])->assertInertia(fn (Assert $p) => $p->where('grupos.total', 0));
    });

    it('audita una sola entrada cruce_resuelto con los registros descartados', function () {
        $u = escenarioCruces();
        [$a, $b] = [registroDe($u['l1'])->id, registroDe($u['l3'])->id];

        resolverCruce($u['admin'], ['cedula' => '100', 'conservar_id' => registroDe($u['l2'])->id])->assertSessionHasNoErrors();

        expect(detallesDeAuditoria('cruce_resuelto'))->toBe([
            'cédula 100: Duplicado resuelto a favor de L-002 - Beto Ruiz; descartados: referido #'.min($a, $b).', referido #'.max($a, $b),
        ])->and(detallesDeAuditoria('descarte'))->toBe([]);
        assertDatabaseHas('auditoria', ['accion' => 'cruce_resuelto', 'usuario_id' => $u['admin']->id]);
    });

    it('anuncia el evento CruceResuelto', function () {
        $u = escenarioCruces();
        $descartados = [registroDe($u['l1'])->id, registroDe($u['l2'])->id];
        sort($descartados);
        Event::fake([CruceResuelto::class]);

        resolverCruce($u['admin'], ['cedula' => '100', 'conservar_id' => registroDe($u['l3'])->id]);

        Event::assertDispatched(CruceResuelto::class, fn (CruceResuelto $e) => $e->usuario->is($u['admin'])
            && $e->cedula === '100'
            && $e->motivo === 'Duplicado resuelto a favor de L-003 - Lina Gil'
            && $e->descartados === $descartados);
    });

    it('la cédula se escribe con o sin separadores', function (string $cedula) {
        $u = escenarioCruces();

        resolverCruce($u['admin'], ['cedula' => $cedula, 'conservar_id' => registroDe($u['l1'])->id])->assertSessionHasNoErrors();

        expect(Referido::query()->where('cedula', '100')->activos()->count())->toBe(1);
    })->with(['con punto' => ['1.00'], 'con cero adelante' => ['0100'], 'con espacios' => [' 100 ']]);

    it('el coordinador resuelve un cruce entre sus líderes o con sus propios registros', function () {
        $u = escenarioCruces();
        $propio = Referido::factory()->de($u['c1'])->create(['cedula' => '200']);

        resolverCruce($u['c1'], ['cedula' => '200', 'conservar_id' => $propio->id])->assertSessionHasNoErrors();

        expect(registroDe($u['l1'], '200')->estado)->toBe(EstadoReferido::Descartado)
            ->and($propio->refresh()->estado)->toBe(EstadoReferido::Activo);
    });

    it('el coordinador no resuelve un cruce que involucra a otro coordinador', function () {
        $u = escenarioCruces();

        resolverCruce($u['c1'], ['cedula' => '100', 'conservar_id' => registroDe($u['l1'])->id])->assertForbidden();

        expect(Referido::query()->where('cedula', '100')->activos()->count())->toBe(3)
            ->and(detallesDeAuditoria('cruce_resuelto'))->toBe([]);
    });

    it('vuelve a revisar el alcance con los registros ya bloqueados', function () {
        $u = escenarioCruces();
        $propio = Referido::factory()->de($u['c1'])->create(['cedula' => '200']);
        // Entre la revisión del controlador y el bloqueo, un líder de otro coordinador registró la cédula.
        $intruso = Referido::factory()->de($u['l3'])->create(['cedula' => '200']);

        expect(fn () => app(ResolverCruce::class)->handle($u['c1'], '200', $propio->id))
            ->toThrow(AuthorizationException::class, 'Este cruce involucra líderes de otro coordinador. Debe resolverlo el administrador.');

        expect($intruso->refresh()->estado)->toBe(EstadoReferido::Activo)
            ->and(registroDe($u['l1'], '200')->estado)->toBe(EstadoReferido::Activo)
            ->and(detallesDeAuditoria('cruce_resuelto'))->toBe([]);
    });

    it('un cruce sin registros del alcance del coordinador no existe para él', function () {
        $u = escenarioCruces();
        Referido::factory()->de($u['l3'])->create(['cedula' => '600']);
        $conservar = Referido::factory()->de($u['l4'])->create(['cedula' => '600']);

        resolverCruce($u['c1'], ['cedula' => '600', 'conservar_id' => $conservar->id])->assertNotFound();
    });

    it('rechaza un cruce que ya no existe o un registro elegido que no vale', function (string $cedula, Closure $conservar) {
        $u = escenarioCruces();

        resolverCruce($u['admin'], ['cedula' => $cedula, 'conservar_id' => $conservar($u)])
            ->assertSessionHasErrors(['conservar_id' => 'El cruce ya no existe o el registro elegido no es válido.']);

        expect(Referido::query()->where('cedula', '100')->activos()->count())->toBe(3);
    })->with([
        'registro descartado' => ['100', fn (array $u) => registroDe($u['l4'])->id],
        'registro de otra cédula' => ['100', fn (array $u) => registroDe($u['l1'], '300')->id],
        'registro que no existe' => ['100', fn () => 999999],
        'cédula sin cruce' => ['300', fn (array $u) => registroDe($u['l1'], '300')->id],
        'cédula sin registros' => ['999', fn (array $u) => registroDe($u['l1'])->id],
    ]);

    it('si otro usuario lo resolvió antes, avisa que el cruce ya no existe', function () {
        $u = escenarioCruces();
        resolverCruce($u['admin'], ['cedula' => '100', 'conservar_id' => registroDe($u['l1'])->id])->assertSessionHasNoErrors();

        resolverCruce(Usuario::factory()->admin()->create(), ['cedula' => '100', 'conservar_id' => registroDe($u['l2'])->id])
            ->assertSessionHasErrors(['conservar_id' => 'El cruce ya no existe o el registro elegido no es válido.']);

        expect(registroDe($u['l1'])->estado)->toBe(EstadoReferido::Activo)
            ->and(detallesDeAuditoria('cruce_resuelto'))->toHaveCount(1);
    });

    it('valida la cédula y el registro elegido', function (array $datos, array $errores) {
        resolverCruce(Usuario::factory()->admin()->create(), $datos)->assertSessionHasErrors($errores);
    })->with([
        'vacío' => [[], ['cedula', 'conservar_id']],
        'cédula con letras' => [['cedula' => 'abc', 'conservar_id' => 1], ['cedula']],
        'registro no numérico' => [['cedula' => '100', 'conservar_id' => 'x'], ['conservar_id']],
    ]);

    it('el líder descartado ya no ve a esa persona', function () {
        $u = escenarioCruces();

        resolverCruce($u['admin'], ['cedula' => '100', 'conservar_id' => registroDe($u['l2'])->id])->assertSessionHasNoErrors();

        // La búsqueda también encuentra teléfonos que contienen "100": se revisa solo la cédula.
        ingresarComo($u['l1'])->get(route('referidos.index', ['q' => '100']))
            ->assertInertia(fn (Assert $p) => $p->where(
                'filas.data',
                fn (Collection $filas): bool => $filas->where('cedula', '100')->isEmpty(),
            ));
    });

    it('el líder, el testigo y el encuestador no resuelven cruces', function (string $rol) {
        $u = escenarioCruces();

        resolverCruce(Usuario::factory()->{$rol}()->create(), ['cedula' => '100', 'conservar_id' => registroDe($u['l1'])->id])->assertForbidden();
    })->with(['líder' => ['lider'], 'testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('el soporte resuelve como el administrador, sin saltarse las reglas', function () {
        $u = escenarioCruces();
        $soporte = Usuario::factory()->soporte()->create();

        resolverCruce($soporte, ['cedula' => '100', 'conservar_id' => registroDe($u['l4'])->id])->assertSessionHasErrors('conservar_id');
        resolverCruce($soporte, ['cedula' => '100', 'conservar_id' => registroDe($u['l3'])->id])->assertSessionHasNoErrors();

        expect(Referido::query()->where('cedula', '100')->activos()->pluck('lider_id')->all())->toBe([$u['l3']->id]);
    });
});
