<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;

/** Restaura una respuesta anulada (RF-CON-07): borra el motivo y quién la anuló. */
final class RestaurarRespuesta
{
    public function handle(Usuario $por, Consulta $consulta, ConsultaRespuesta $respuesta): void
    {
        $restaurada = ConsultaRespuesta::query()->whereKey($respuesta->id)->where('anulada', true)
            ->update(['anulada' => false, 'motivo_anulacion' => null, 'anulada_por' => null]);

        if ($restaurada > 0) {
            ConsultaAuditada::dispatch($por, 'consulta_respuesta_restaurada', __('consultas.anulacion.detalle_restaurada', [
                'nombre' => $consulta->nombre, 'id' => $respuesta->id,
            ]));
        }
    }
}
