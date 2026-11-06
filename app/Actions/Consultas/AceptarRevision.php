<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Enums\EstadoRevision;
use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\ConsultaRevision;
use App\Models\Usuario;
use App\Support\PreguntasConsulta;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Convierte una respuesta por revisar en una que cuenta (RF-CON-13), con su hora de captura, aunque
 * la consulta esté cerrada o el barrio ya no esté asignado. Debe coincidir con las preguntas actuales.
 */
final class AceptarRevision
{
    /** @throws ValidationException si ya se revisó o no coincide con las preguntas actuales */
    public function handle(Usuario $por, Consulta $consulta, ConsultaRevision $revision): void
    {
        abort_if($revision->consulta_id !== $consulta->id, 404);

        DB::transaction(function () use ($por, $consulta, $revision): void {
            $actual = ConsultaRevision::query()->whereKey($revision->id)->lockForUpdate()->firstOrFail();

            if ($actual->estado !== EstadoRevision::PorRevisar) {
                throw ValidationException::withMessages(['revision' => __('consultas.revision.ya_revisada')]);
            }

            $valores = PreguntasConsulta::resolver($consulta->preguntas()->with('opciones')->get(), $actual->respuestas);

            if ($valores['error'] !== null || $actual->barrio_id === null) {
                throw ValidationException::withMessages(['revision' => __('consultas.revision.no_coincide')]);
            }

            $respuesta = ConsultaRespuesta::conValores([
                'consulta_id' => $consulta->id,
                'encuestador_id' => $actual->encuestador_id,
                'barrio_id' => $actual->barrio_id,
                'cliente_id' => $actual->cliente_id,
                'capturada_en' => $actual->capturada_en,
                'recibida_en' => $actual->recibida_en,
            ], $valores['valores']);

            $actual->update([
                'estado' => EstadoRevision::Aceptada, 'revisada_por' => $por->id, 'revisada_en' => now(), 'respuesta_id' => $respuesta->id,
            ]);
        });

        ConsultaAuditada::dispatch($por, 'consulta_revision_aceptada', __('consultas.revision.detalle_aceptada', [
            'nombre' => $consulta->nombre, 'id' => $revision->id,
        ]));
    }
}
