<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * @param  list<array<string, mixed>>  $filas
 * @return TestResponse<Response>
 */
function asignar(Consulta $consulta, array $filas, ?Usuario $quien = null): TestResponse
{
    return ingresarComo($quien ?? adminConsultas())->from(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'metas']))
        ->put(route('consultas.asignaciones', $consulta), ['filas' => $filas]);
}

/** @return array<int, array{encuestador_id: int, barrio_id: int, meta: int}> */
function asignacionesDe(Consulta $consulta): array
{
    return ConsultaAsignacion::query()->where('consulta_id', $consulta->id)
        ->orderBy('encuestador_id')->orderBy('barrio_id')->get(['encuestador_id', 'barrio_id', 'meta'])
        ->map(fn (ConsultaAsignacion $a): array => $a->only(['encuestador_id', 'barrio_id', 'meta']))->all();
}

describe('RF-CON-05 Barrios y metas', function () {
    it('guardar reemplaza todas las asignaciones, un par repetido queda una vez (gana el último) y se audita', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo']);
        [$e1, $e2] = Usuario::factory()->encuestador()->count(2)->create()->all();
        [$b1, $b2] = Barrio::factory()->count(2)->create()->all();
        ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id, 'encuestador_id' => $e2->id, 'barrio_id' => $b2->id]);
        $otra = ConsultaAsignacion::factory()->create();

        asignar($consulta, [
            ['encuestador_id' => $e1->id, 'barrio_id' => $b1->id, 'meta' => 30],
            ['encuestador_id' => $e1->id, 'barrio_id' => $b2->id, 'meta' => 0],
            ['encuestador_id' => $e1->id, 'barrio_id' => $b1->id, 'meta' => 45],
        ])->assertRedirect(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'metas']))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '2 asignaciones guardadas']);

        expect(asignacionesDe($consulta))->toBe([
            ['encuestador_id' => $e1->id, 'barrio_id' => $b1->id, 'meta' => 45],
            ['encuestador_id' => $e1->id, 'barrio_id' => $b2->id, 'meta' => 0],
        ])->and(ConsultaAsignacion::query()->where('consulta_id', $otra->consulta_id)->count())->toBe(1)
            ->and(detallesDeAuditoria('consulta_asignaciones'))->toBe(['Sondeo: 2 asignaciones']);
    });

    it('guardar sin filas quita todas; las respuestas de lo quitado se conservan', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo']);
        $asignacion = ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id]);
        ConsultaRespuesta::factory()->create(['consulta_id' => $consulta->id, 'encuestador_id' => $asignacion->encuestador_id, 'barrio_id' => $asignacion->barrio_id]);

        asignar($consulta, [])->assertSessionHasNoErrors();

        expect(asignacionesDe($consulta))->toBe([])
            ->and($consulta->respuestas()->count())->toBe(1)
            ->and(detallesDeAuditoria('consulta_asignaciones'))->toBe(['Sondeo: 0 asignaciones']);
    });

    it('acepta encuestadores inactivos, barrios inactivos y consultas cerradas', function () {
        $consulta = Consulta::factory()->cerrada()->create();
        $encuestador = Usuario::factory()->encuestador()->inactivo()->create();
        $barrio = Barrio::factory()->create(['activo' => false]);

        asignar($consulta, [['encuestador_id' => $encuestador->id, 'barrio_id' => $barrio->id, 'meta' => 10]])->assertSessionHasNoErrors();

        expect(asignacionesDe($consulta))->toHaveCount(1);
    });

    it('rechaza filas incompletas, usuarios que no son encuestadores, barrios que no existen y metas fuera de rango', function (Closure $fila, string $mensaje) {
        $consulta = Consulta::factory()->create();
        ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id]);
        $encuestador = Usuario::factory()->encuestador()->create();
        $barrio = Barrio::factory()->create();

        asignar($consulta, [
            ['encuestador_id' => $encuestador->id, 'barrio_id' => $barrio->id, 'meta' => 30],
            $fila($encuestador, $barrio),
        ])->assertSessionHasErrors(['filas' => $mensaje]);

        expect(asignacionesDe($consulta))->toHaveCount(1)
            ->and(detallesDeAuditoria('consulta_asignaciones'))->toBe([]);
    })->with([
        'sin encuestador' => [fn (Usuario $e, Barrio $b) => ['encuestador_id' => null, 'barrio_id' => $b->id, 'meta' => 30], 'Complete el encuestador y el barrio de cada fila, o quite las filas vacías.'],
        'sin barrio' => [fn (Usuario $e, Barrio $b) => ['encuestador_id' => $e->id, 'barrio_id' => '', 'meta' => 30], 'Complete el encuestador y el barrio de cada fila, o quite las filas vacías.'],
        'un líder' => [fn (Usuario $e, Barrio $b) => ['encuestador_id' => Usuario::factory()->lider()->create()->id, 'barrio_id' => $b->id, 'meta' => 30], 'Uno de los usuarios asignados no es encuestador.'],
        'el soporte' => [fn (Usuario $e, Barrio $b) => ['encuestador_id' => Usuario::factory()->soporte()->create()->id, 'barrio_id' => $b->id, 'meta' => 30], 'Uno de los usuarios asignados no es encuestador.'],
        'un usuario que no existe' => [fn (Usuario $e, Barrio $b) => ['encuestador_id' => 999999, 'barrio_id' => $b->id, 'meta' => 30], 'Uno de los usuarios asignados no es encuestador.'],
        'un barrio que no existe' => [fn (Usuario $e, Barrio $b) => ['encuestador_id' => $e->id, 'barrio_id' => 999999, 'meta' => 30], 'Uno de los barrios no existe.'],
        'meta negativa' => [fn (Usuario $e, Barrio $b) => ['encuestador_id' => $e->id, 'barrio_id' => $b->id, 'meta' => -1], 'La meta debe ser un número entre 0 y 5.000.'],
        'meta de 5.001' => [fn (Usuario $e, Barrio $b) => ['encuestador_id' => $e->id, 'barrio_id' => $b->id, 'meta' => 5001], 'La meta debe ser un número entre 0 y 5.000.'],
        'meta con decimales' => [fn (Usuario $e, Barrio $b) => ['encuestador_id' => $e->id, 'barrio_id' => $b->id, 'meta' => 2.5], 'La meta debe ser un número entre 0 y 5.000.'],
    ]);

    it('admite hasta 2.000 filas', function () {
        $consulta = Consulta::factory()->create();
        $encuestador = Usuario::factory()->encuestador()->create();
        $barrio = Barrio::factory()->create();
        $fila = ['encuestador_id' => $encuestador->id, 'barrio_id' => $barrio->id, 'meta' => 1];

        asignar($consulta, array_fill(0, 2001, $fila))
            ->assertSessionHasErrors(['filas' => 'Máximo 2.000 asignaciones por consulta.']);
        asignar($consulta, array_fill(0, 2000, $fila))->assertSessionHasNoErrors();
    });

    it('los demás roles no asignan (403)', function (string $rol) {
        $consulta = Consulta::factory()->create();

        asignar($consulta, [], Usuario::factory()->{$rol}()->create())->assertForbidden();
    })->with(['coordinador', 'lider', 'encuestador']);

    it('la pestaña trae las asignaciones, los encuestadores y los barrios, y no se calcula en otras pestañas', function () {
        $consulta = Consulta::factory()->create();
        $activo = Usuario::factory()->encuestador()->create(['codigo' => 'E-002', 'nombre' => 'Beatriz']);
        $inactivo = Usuario::factory()->encuestador()->inactivo()->create(['codigo' => 'E-001', 'nombre' => 'Alba']);
        Usuario::factory()->lider()->create();
        $centro = Barrio::factory()->create(['nombre' => 'Centro']);
        $alto = Barrio::factory()->create(['nombre' => 'Alto', 'activo' => false]);
        ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id, 'encuestador_id' => $inactivo->id, 'barrio_id' => $alto->id, 'meta' => 12]);

        ingresarComo(adminConsultas())->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'metas']))
            ->assertInertia(fn (Assert $p) => $p
                ->where('metas.asignaciones', [['encuestador_id' => $inactivo->id, 'barrio_id' => $alto->id, 'meta' => 12]])
                ->where('metas.encuestadores', [
                    ['id' => $inactivo->id, 'codigo' => 'E-001', 'nombre' => 'Alba', 'activo' => false],
                    ['id' => $activo->id, 'codigo' => 'E-002', 'nombre' => 'Beatriz', 'activo' => true],
                ])
                ->where('metas.barrios', [
                    ['id' => $alto->id, 'nombre' => 'Alto', 'activo' => false],
                    ['id' => $centro->id, 'nombre' => 'Centro', 'activo' => true],
                ]));

        ingresarComo(adminConsultas())->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'configuracion']))
            ->assertInertia(fn (Assert $p) => $p->where('metas', null));
    });
});
