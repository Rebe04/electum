<?php

declare(strict_types=1);

use App\Models\AgendaEvento;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/** Hora de Colombia en UTC. */
function enBogota(int $m, int $d, int $h = 10): CarbonImmutable
{
    return CarbonImmutable::create(2026, $m, $d, $h, 0, 0, 'America/Bogota')->utc();
}

/**
 * @param  TestResponse<Response>  $respuesta
 * @return array<string, list<array<int, mixed>>>
 */
function libroDeAgenda(TestResponse $respuesta): array
{
    $respuesta->assertOk();
    $ruta = tempnam(sys_get_temp_dir(), 'agenda').'.xlsx';
    file_put_contents($ruta, $respuesta->streamedContent());

    return leerLibro($ruta);
}

/** @return array{luis: Usuario, carla: Usuario, sin: Usuario} */
function escenarioAgenda(): array
{
    $luis = Usuario::factory()->lider()->create(['codigo' => 'L-001', 'nombre' => 'Luis Rojas']);
    $carla = Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Gómez']);
    $sin = Usuario::factory()->lider()->create(['codigo' => 'L-002', 'nombre' => 'Sofía Herrera']);
    Usuario::factory()->lider()->inactivo()->create(['codigo' => 'L-003']);

    AgendaEvento::factory()->realizado(30)->create(['responsable_id' => $luis->id, 'inicio' => enBogota(10, 5)]);
    AgendaEvento::factory()->realizado(20)->create(['responsable_id' => $luis->id, 'inicio' => enBogota(10, 8)]);
    AgendaEvento::factory()->cancelado()->create(['responsable_id' => $luis->id, 'inicio' => enBogota(10, 9)]);
    $movido = AgendaEvento::factory()->create(['responsable_id' => $carla->id, 'inicio' => enBogota(10, 30)]);
    $movido->forceFill(['estado' => 'reprogramada', 'reprogramaciones' => 2])->save();
    AgendaEvento::factory()->create(['responsable_id' => null, 'inicio' => enBogota(11, 2)]);

    return ['luis' => $luis, 'carla' => $carla, 'sin' => $sin];
}

describe('RF-AGE-09 Informe de la agenda', function () {
    it('"Hasta" antes de "Desde" es un error en Hasta, en el informe y en el Excel', function () {
        $caso = ingresarComo(adminAlmacen());

        $caso->from(route('agenda.informe'))->get(route('agenda.informe', ['desde' => '2026-10-21', 'hasta' => '2026-10-20']))
            ->assertRedirect(route('agenda.informe'))
            ->assertSessionHasErrors(['hasta' => 'La fecha final no puede ser anterior a la inicial.']);
        $caso->from(route('agenda.informe'))->get(route('agenda.informe.excel', ['desde' => '2026-10-21', 'hasta' => '2026-10-20']))
            ->assertSessionHasErrors('hasta');
    });

    it('cuenta por responsable, suma reprogramaciones y asistentes, y lista a quien no ha programado', function () {
        escenarioAgenda();

        ingresarComo(adminAlmacen())->get(route('agenda.informe'))
            ->assertInertia(fn (Assert $p) => $p->component('Agenda/Informe')
                ->where('cifras', ['eventos' => 5, 'realizadas' => 2, 'canceladas' => 1, 'asistentes' => 50])
                ->where('responsables.0.responsable', 'L-001 · Luis Rojas')
                ->where('responsables.0.eventos', 3)
                ->where('responsables.0.realizadas', 2)
                ->where('responsables.0.canceladas', 1)
                ->where('responsables.0.pendientes', 0)
                ->where('responsables.0.asistentes', 50)
                ->where('responsables.1.responsable', 'C-001 · Carla Gómez')
                ->where('responsables.1.reprogramaciones', 2)
                ->where('responsables.2.responsable', 'Sin responsable')
                ->where('sin_programar', [['codigo' => 'L-002', 'nombre' => 'Sofía Herrera', 'rol' => 'Líder']]));
    });

    it('filtra por fechas locales; quien no programó en el rango sale en "Sin programar"', function () {
        escenarioAgenda();

        ingresarComo(adminAlmacen())->get(route('agenda.informe', ['desde' => '2026-10-06', 'hasta' => '2026-10-30']))
            ->assertInertia(fn (Assert $p) => $p->where('cifras.eventos', 3)
                ->where('sin_programar', fn (Collection $s) => $s->pluck('codigo')->all() === ['L-002']));
        ingresarComo(adminAlmacen())->get(route('agenda.informe', ['desde' => '2026-11-01']))
            ->assertInertia(fn (Assert $p) => $p->where('cifras.eventos', 1)
                ->where('sin_programar', fn (Collection $s) => $s->pluck('codigo')->all() === ['C-001', 'L-001', 'L-002']));
    });

    it('el Excel trae Detalle, Resumen y Sin programar, y se audita', function () {
        escenarioAgenda();

        $libro = libroDeAgenda(ingresarComo(adminAlmacen())->get(route('agenda.informe.excel', ['hasta' => '2026-10-31'])));

        expect(array_keys($libro))->toBe(['Detalle', 'Resumen', 'Sin programar'])
            ->and(array_slice($libro['Detalle'], 3))->toHaveCount(4)
            ->and($libro['Detalle'][3][0])->toBe('2026-10-05')
            ->and($libro['Resumen'][3])->toBe(['L-001 · Luis Rojas', 'Líder', 3, 2, 1, 0, 0, 50, '2026-10-09'])
            ->and($libro['Sin programar'][3])->toBe(['L-002', 'Sofía Herrera', 'Líder'])
            ->and(detallesDeAuditoria('agenda_exportada'))->toBe(['hasta 2026-10-31: 4 eventos']);
    });

    it('solo el administrador ve el informe (403 para el coordinador de agenda)', function (string $rol, int $estado) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('agenda.informe'))->assertStatus($estado);
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('agenda.informe.excel'))->assertStatus($estado);
    })->with([
        'admin' => ['admin', 200],
        'coordinador de agenda' => ['coordinadorAgenda', 403],
        'coordinador' => ['coordinador', 403],
    ]);
});
