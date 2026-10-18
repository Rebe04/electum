<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\Usuario;
use Illuminate\Validation\ValidationException;

/**
 * Anula respuestas no anuladas de una consulta, con su motivo (RF-CON-07): dejan de contar en los
 * resultados y se pueden restaurar. Las ya anuladas o de otra consulta no se tocan.
 */
final class AnularRespuestas
{
    /**
     * @param  list<int>  $ids
     *
     * @throws ValidationException si ninguna se pudo anular
     */
    public function handle(Usuario $por, Consulta $consulta, array $ids, string $motivo): int
    {
        $anuladas = $consulta->respuestas()
            ->whereKey($ids)
            ->where('anulada', false)
            ->update(['anulada' => true, 'motivo_anulacion' => $motivo, 'anulada_por' => $por->id]);

        if ($anuladas === 0) {
            throw ValidationException::withMessages(['respuestas' => __('consultas.anulacion.ninguna')]);
        }

        ConsultaAuditada::dispatch($por, 'consulta_respuesta_anulada', __('consultas.anulacion.detalle_anuladas', [
            'nombre' => $consulta->nombre, 'n' => $anuladas, 'motivo' => $motivo,
        ]));

        return $anuladas;
    }
}
