<?php

declare(strict_types=1);

use App\Enums\EstadoRevision;
use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
use App\Models\ConsultaRevision;
use App\Models\Usuario;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Una respuesta que llegó cuando la consulta ya estaba cerrada.
 *
 * @return array{consulta: Consulta, revision: ConsultaRevision, encuestador: Usuario, barrio: Barrio}
 */
function porRevisar(): array
{
    $consulta = consultaConPreguntas(['Voto' => ['Ana', 'Beto'], 'Edad' => ['Joven', 'Mayor']], 'Voto');
    $asignacion = ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id]);
    $consulta->update(['estado' => 'cerrada']);
    $preguntas = $consulta->preguntas()->with('opciones')->get();

    ingresarComo($asignacion->encuestador)->postJson(route('respuestas.store'), [
        'cliente_id' => (string) Str::uuid(),
        'consulta_id' => $consulta->id,
        'barrio_id' => $asignacion->barrio_id,
        'respuestas' => [
            (string) $preguntas[0]->id => (string) $preguntas[0]->opciones->firstWhere('texto', 'Beto')?->id,
            (string) $preguntas[1]->id => (string) $preguntas[1]->opciones->firstWhere('texto', 'Mayor')?->id,
        ],
        'capturada_en' => now()->subHours(2)->toIso8601String(),
    ])->assertOk()->assertJson(['por_revisar' => true]);

    return ['consulta' => $consulta, 'revision' => ConsultaRevision::query()->sole(), 'encuestador' => $asignacion->encuestador, 'barrio' => $asignacion->barrio];
}

describe('RF-CON-13 Respuestas por revisar', function () {
    it('no cuentan en resultados ni en avance, y Trabajo de campo las lista sin mostrar las respuestas (RN-19)', function () {
        ['consulta' => $consulta, 'revision' => $revision, 'encuestador' => $e, 'barrio' => $b] = porRevisar();

        ingresarComo(adminConsultas())->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'campo']))
            ->assertInertia(fn (Assert $p) => $p
                ->where('campo.kpis.recibidas', 0)
                ->where('campo.kpis.por_revisar', 1)
                ->where('campo.por_revisar', [[
                    'id' => $revision->id,
                    'hora' => $revision->capturada_en->setTimezone('America/Bogota')->format('m-d H:i'),
                    'barrio' => $b->nombre,
                    'encuestador' => "{$e->codigo} · {$e->nombre}",
                    'motivo' => 'Esta consulta ya fue cerrada por el administrador.',
                ]]));
        ingresarComo(adminConsultas())->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'resultados']))
            ->assertInertia(fn (Assert $p) => $p->where('resultados.n', 0));
    });

    it('la lista de consultas dice cuántas hay por revisar', function () {
        ['consulta' => $consulta] = porRevisar();

        ingresarComo(adminConsultas())->get(route('consultas.index'))
            ->assertInertia(fn (Assert $p) => $p->where('consultas.0.id', $consulta->id)->where('consultas.0.por_revisar', 1));
    });

    it('aceptar la convierte en respuesta con su hora de captura, aunque la consulta esté cerrada, y lo audita', function () {
        ['consulta' => $consulta, 'revision' => $revision, 'encuestador' => $e, 'barrio' => $b] = porRevisar();
        $admin = adminConsultas();

        ingresarComo($admin)->from(route('consultas.show', $consulta))
            ->post(route('consultas.revisiones.aceptar', [$consulta, $revision]))
            ->assertRedirect(route('consultas.show', $consulta))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Respuesta aceptada']);

        $respuesta = ConsultaRespuesta::query()->sole();
        $revision->refresh();
        expect($respuesta->encuestador_id)->toBe($e->id)
            ->and($respuesta->barrio_id)->toBe($b->id)
            ->and($respuesta->cliente_id)->toBe($revision->cliente_id)
            ->and($respuesta->capturada_en->equalTo($revision->capturada_en))->toBeTrue()
            ->and($respuesta->valores()->with('opcion')->get()->map(fn ($v) => $v->opcion->texto)->sort()->values()->all())->toBe(['Beto', 'Mayor'])
            ->and($revision->estado)->toBe(EstadoRevision::Aceptada)
            ->and($revision->revisada_por)->toBe($admin->id)
            ->and($revision->respuesta_id)->toBe($respuesta->id)
            ->and(detallesDeAuditoria('consulta_revision_aceptada'))->toBe(["{$consulta->nombre}: respuesta {$revision->id}"]);

        ingresarComo($admin)->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'resultados']))
            ->assertInertia(fn (Assert $p) => $p->where('resultados.n', 1));
    });

    it('el reintento del celular después de aceptarla no la duplica', function () {
        ['consulta' => $consulta, 'revision' => $revision, 'encuestador' => $e, 'barrio' => $b] = porRevisar();
        ingresarComo(adminConsultas())->post(route('consultas.revisiones.aceptar', [$consulta, $revision]));

        ingresarComo($e)->postJson(route('respuestas.store'), [
            'cliente_id' => $revision->cliente_id, 'consulta_id' => $consulta->id, 'barrio_id' => $b->id, 'respuestas' => [],
        ])->assertOk()->assertJson(['repetida' => true]);

        expect(ConsultaRespuesta::query()->count())->toBe(1);
    });

    it('no se acepta si no coincide con las preguntas actuales o el barrio ya no existe', function (Closure $romper) {
        ['consulta' => $consulta, 'revision' => $revision] = porRevisar();
        $romper($consulta, $revision);

        ingresarComo(adminConsultas())->from(route('consultas.show', $consulta))
            ->post(route('consultas.revisiones.aceptar', [$consulta, $revision]))
            ->assertSessionHasErrors(['revision' => 'Esta respuesta no coincide con las preguntas actuales: no se puede aceptar.']);

        expect(ConsultaRespuesta::query()->count())->toBe(0)
            ->and($revision->refresh()->estado)->toBe(EstadoRevision::PorRevisar);
    })->with([
        'otra respuesta' => [fn (Consulta $c, ConsultaRevision $r) => $r->update(['respuestas' => ['999' => '1']])],
        'sin barrio' => [fn (Consulta $c, ConsultaRevision $r) => $r->update(['barrio_id' => null])],
    ]);

    it('descartar exige motivo, no borra y lo audita', function () {
        ['consulta' => $consulta, 'revision' => $revision] = porRevisar();
        $admin = adminConsultas();

        ingresarComo($admin)->from(route('consultas.show', $consulta))
            ->delete(route('consultas.revisiones.descartar', [$consulta, $revision]), ['motivo' => '  '])
            ->assertSessionHasErrors('motivo');
        ingresarComo($admin)->from(route('consultas.show', $consulta))
            ->delete(route('consultas.revisiones.descartar', [$consulta, $revision]), ['motivo' => 'Era una prueba'])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Respuesta descartada']);

        $revision->refresh();
        expect(ConsultaRevision::query()->count())->toBe(1)
            ->and($revision->estado)->toBe(EstadoRevision::Descartada)
            ->and($revision->motivo_descarte)->toBe('Era una prueba')
            ->and(ConsultaRespuesta::query()->count())->toBe(0)
            ->and(detallesDeAuditoria('consulta_revision_descartada'))->toBe(["{$consulta->nombre}: respuesta {$revision->id}. Era una prueba"]);
    });

    it('una ya revisada no se vuelve a revisar', function () {
        ['consulta' => $consulta, 'revision' => $revision] = porRevisar();
        $admin = adminConsultas();
        ingresarComo($admin)->delete(route('consultas.revisiones.descartar', [$consulta, $revision]), ['motivo' => 'x']);

        ingresarComo($admin)->from(route('consultas.show', $consulta))
            ->post(route('consultas.revisiones.aceptar', [$consulta, $revision]))
            ->assertSessionHasErrors(['revision' => 'Esta respuesta ya se revisó.']);
        ingresarComo($admin)->from(route('consultas.show', $consulta))
            ->delete(route('consultas.revisiones.descartar', [$consulta, $revision]), ['motivo' => 'y'])
            ->assertSessionHasErrors(['revision' => 'Esta respuesta ya se revisó.']);
    });

    it('la de otra consulta responde 404', function () {
        ['revision' => $revision] = porRevisar();
        $otra = Consulta::factory()->create();

        ingresarComo(adminConsultas())->post(route('consultas.revisiones.aceptar', [$otra, $revision]))->assertNotFound();
    });

    it('solo el administrador las revisa: ni el candidato ni los demás roles (403)', function (string $rol) {
        ['consulta' => $consulta, 'revision' => $revision] = porRevisar();
        $sesion = ingresarComo(Usuario::factory()->{$rol}()->create());

        $sesion->post(route('consultas.revisiones.aceptar', [$consulta, $revision]))->assertForbidden();
        $sesion->delete(route('consultas.revisiones.descartar', [$consulta, $revision]), ['motivo' => 'x'])->assertForbidden();
    })->with(['candidato', 'coordinador', 'lider', 'encuestador']);

    it('con una por revisar, la consulta no se elimina y sus preguntas no se cambian', function () {
        ['consulta' => $consulta] = porRevisar();

        expect($consulta->tieneRespuestas())->toBeTrue();

        ingresarComo(adminConsultas())->from(route('consultas.show', $consulta))
            ->delete(route('consultas.destroy', $consulta))
            ->assertSessionHasErrors(['consulta' => 'La consulta ya tiene respuestas. Ciérrela en lugar de eliminarla.']);
    });

    it('un encuestador con respuestas por revisar no deja de ser encuestador', function () {
        ['encuestador' => $e] = porRevisar();

        ingresarComo(adminConsultas())->from(route('usuarios.index'))->put(route('usuarios.update', $e), [
            'rol' => 'lider', 'nombre' => $e->nombre, 'activo' => true,
        ])->assertSessionHasErrors('rol');
    });

    it('el barrio de una respuesta por revisar cuenta como en uso', function () {
        ['barrio' => $b, 'consulta' => $consulta] = porRevisar();
        $consulta->asignaciones()->delete();

        expect($b->enUso())->toBeTrue();
    });
});

describe('RF-CON-04 Consulta eliminada a la que le llegan respuestas', function () {
    /** @return array{consulta: Consulta, encuestador: Usuario} */
    function eliminadaConRespuesta(): array
    {
        $consulta = consultaConPreguntas(['Voto' => ['Ana', 'Beto']], 'Voto');
        $asignacion = ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id]);
        $encuestador = $asignacion->encuestador;
        $barrio = $asignacion->barrio_id;
        $datos = [
            'cliente_id' => (string) Str::uuid(), 'consulta_id' => $consulta->id, 'barrio_id' => $barrio,
            'respuestas' => [(string) $consulta->preguntas()->value('id') => (string) $consulta->preguntas()->first()?->opciones()->value('id')],
        ];
        ingresarComo(adminConsultas())->delete(route('consultas.destroy', $consulta))->assertRedirect();
        ingresarComo($encuestador)->postJson(route('respuestas.store'), $datos)->assertOk()->assertJson(['por_revisar' => true]);

        return ['consulta' => $consulta, 'encuestador' => $encuestador];
    }

    it('la lista avisa cuántas llegaron y restaurarla la deja cerrada, para revisarlas', function () {
        ['consulta' => $consulta] = eliminadaConRespuesta();

        ingresarComo(adminConsultas())->get(route('consultas.index'))
            ->assertInertia(fn (Assert $p) => $p->where('consultas', [])
                ->where('eliminadas', [['id' => $consulta->id, 'nombre' => $consulta->nombre, 'por_revisar' => 1]]));

        ingresarComo(adminConsultas())->post(route('consultas.recuperar', $consulta))
            ->assertRedirect(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'campo']));

        $consulta = Consulta::query()->findOrFail($consulta->id);
        expect($consulta->estado->value)->toBe('cerrada')
            ->and($consulta->asignaciones()->count())->toBe(0)
            ->and(detallesDeAuditoria('consulta_restaurada'))->toBe([$consulta->nombre]);

        ingresarComo(adminConsultas())->post(route('consultas.revisiones.aceptar', [$consulta, ConsultaRevision::query()->sole()]));
        expect(ConsultaRespuesta::query()->count())->toBe(1);
    });

    it('restaurar una consulta que no está eliminada responde 404 y no la cierra', function () {
        $consulta = Consulta::factory()->create();

        ingresarComo(adminConsultas())->post(route('consultas.recuperar', $consulta))->assertNotFound();

        expect($consulta->refresh()->estado->value)->toBe('abierta')
            ->and(detallesDeAuditoria('consulta_restaurada'))->toBe([]);
    });

    it('una consulta eliminada sin respuestas no aparece en el aviso', function () {
        $consulta = Consulta::factory()->create();
        ingresarComo(adminConsultas())->delete(route('consultas.destroy', $consulta));

        ingresarComo(adminConsultas())->get(route('consultas.index'))
            ->assertInertia(fn (Assert $p) => $p->where('eliminadas', []));
    });
});

describe('RF-CON-10 La hoja Por revisar del Excel', function () {
    it('lleva las respuestas con su texto, el motivo y el estado; sin ninguna, la hoja no existe', function () {
        ['consulta' => $consulta, 'encuestador' => $e, 'barrio' => $b] = porRevisar();
        $admin = adminConsultas();
        $descargar = function (Consulta $c) use ($admin): array {
            $ruta = tempnam(sys_get_temp_dir(), 'consulta').'.xlsx';
            file_put_contents($ruta, ingresarComo($admin)->get(route('consultas.exportar', $c))->assertOk()->streamedContent());

            return leerLibro($ruta);
        };

        $libro = $descargar($consulta);
        $hoja = array_slice($libro['Por revisar'], 2);

        expect($hoja[0])->toBe(['N.º', 'Fecha y hora', 'Barrio / vereda', 'Encuestador', 'Motivo', 'Estado', 'Respuestas'])
            ->and(array_slice($hoja[1], 2))->toBe([$b->nombre, "{$e->codigo} · {$e->nombre}", 'Esta consulta ya fue cerrada por el administrador.', 'Por revisar', 'Voto: Beto; Edad: Mayor'])
            ->and(array_keys($descargar(Consulta::factory()->create())))->toBe(['Respuestas', 'Resumen', 'Avance']);
    });
});
