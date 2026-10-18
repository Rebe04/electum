<?php

declare(strict_types=1);

use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;

describe('RF-CON-07 Anular y restaurar', function () {
    it('anula varias respuestas con motivo, lo audita y dejan de contar', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo']);
        $respuestas = ConsultaRespuesta::factory()->count(3)->create(['consulta_id' => $consulta->id]);
        $admin = adminConsultas();

        ingresarComo($admin)->from(route('consultas.show', $consulta))
            ->post(route('consultas.anular', $consulta), ['respuestas' => $respuestas->take(2)->modelKeys(), 'motivo' => '  Consultas   inventadas '])
            ->assertRedirect(route('consultas.show', $consulta))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Respuestas anuladas']);

        $anulada = $respuestas->first()?->refresh();
        expect($consulta->respuestas()->validas()->count())->toBe(1)
            ->and($anulada?->motivo_anulacion)->toBe('Consultas inventadas')
            ->and($anulada?->anulada_por)->toBe($admin->id)
            ->and(detallesDeAuditoria('consulta_respuesta_anulada'))->toBe(['Sondeo: 2 respuestas. Consultas inventadas']);
    });

    it('ignora las ya anuladas y las de otra consulta; si no queda ninguna, avisa', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo']);
        $valida = ConsultaRespuesta::factory()->create(['consulta_id' => $consulta->id]);
        $yaAnulada = ConsultaRespuesta::factory()->anulada('Antes')->create(['consulta_id' => $consulta->id]);
        $ajena = ConsultaRespuesta::factory()->create();

        ingresarComo(adminConsultas())->post(route('consultas.anular', $consulta), ['respuestas' => [$valida->id, $yaAnulada->id, $ajena->id], 'motivo' => 'Revisadas'])
            ->assertSessionHasNoErrors();

        expect($yaAnulada->refresh()->motivo_anulacion)->toBe('Antes')
            ->and($ajena->refresh()->anulada)->toBeFalse()
            ->and(detallesDeAuditoria('consulta_respuesta_anulada'))->toBe(['Sondeo: 1 respuestas. Revisadas']);

        ingresarComo(adminConsultas())->post(route('consultas.anular', $consulta), ['respuestas' => [$ajena->id], 'motivo' => 'Otra vez'])
            ->assertSessionHasErrors(['respuestas' => 'Ninguna de esas respuestas se puede anular: ya estaban anuladas o no son de esta consulta.']);
    });

    it('exige el motivo (hasta 200) y al menos una respuesta', function (array $datos, string $campo) {
        $consulta = Consulta::factory()->create();
        ConsultaRespuesta::factory()->create(['consulta_id' => $consulta->id]);

        ingresarComo(adminConsultas())->post(route('consultas.anular', $consulta), $datos)->assertSessionHasErrors($campo);

        expect($consulta->respuestas()->validas()->count())->toBe(1);
    })->with([
        'sin motivo' => [['respuestas' => [1], 'motivo' => '  '], 'motivo'],
        'motivo largo' => [['respuestas' => [1], 'motivo' => str_repeat('m', 201)], 'motivo'],
        'sin respuestas' => [['respuestas' => [], 'motivo' => 'x'], 'respuestas'],
        'ids que no son números' => [['respuestas' => ['x'], 'motivo' => 'x'], 'respuestas.0'],
    ]);

    it('restaurar borra motivo y quién anuló, lo audita y vuelve a contar', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo']);
        $respuesta = ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $consulta->id]);

        ingresarComo(adminConsultas())->from(route('consultas.show', $consulta))
            ->delete(route('consultas.restaurar', [$consulta, $respuesta]))
            ->assertRedirect(route('consultas.show', $consulta))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Respuesta restaurada']);

        expect($respuesta->refresh()->only(['anulada', 'motivo_anulacion', 'anulada_por']))->toBe(['anulada' => false, 'motivo_anulacion' => null, 'anulada_por' => null])
            ->and(detallesDeAuditoria('consulta_respuesta_restaurada'))->toBe(["Sondeo: respuesta {$respuesta->id}"]);
    });

    it('restaurar una que no está anulada no hace nada ni se audita', function () {
        $consulta = Consulta::factory()->create();
        $respuesta = ConsultaRespuesta::factory()->create(['consulta_id' => $consulta->id]);

        ingresarComo(adminConsultas())->delete(route('consultas.restaurar', [$consulta, $respuesta]))->assertRedirect();

        expect(detallesDeAuditoria('consulta_respuesta_restaurada'))->toBe([]);
    });

    it('una respuesta de otra consulta responde 404', function () {
        $consulta = Consulta::factory()->create();
        $ajena = ConsultaRespuesta::factory()->anulada()->create();

        ingresarComo(adminConsultas())->delete(route('consultas.restaurar', [$consulta, $ajena]))->assertNotFound();

        expect($ajena->refresh()->anulada)->toBeTrue();
    });

    it('solo el administrador anula y restaura (403)', function (string $rol) {
        $consulta = Consulta::factory()->create();
        $respuesta = ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $consulta->id]);
        $sesion = ingresarComo(Usuario::factory()->{$rol}()->create());

        $sesion->post(route('consultas.anular', $consulta), ['respuestas' => [$respuesta->id], 'motivo' => 'x'])->assertForbidden();
        $sesion->delete(route('consultas.restaurar', [$consulta, $respuesta]))->assertForbidden();
    })->with(['coordinador', 'lider', 'encuestador']);
});
