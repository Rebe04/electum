<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina una consulta sin respuestas (RF-CON-04): borra sus asignaciones y la marca como eliminada,
 * porque un celular puede traer respuestas guardadas sin señal. Con respuestas, incluso anuladas o por
 * revisar, no se elimina: se cierra.
 */
final class EliminarConsulta
{
    /** @throws ValidationException si tiene respuestas */
    public function handle(Usuario $por, Consulta $consulta): void
    {
        DB::transaction(function () use ($consulta): void {
            Consulta::query()->whereKey($consulta->id)->lockForUpdate()->firstOrFail();

            if ($consulta->tieneRespuestas()) {
                throw ValidationException::withMessages(['consulta' => __('consultas.con_respuestas_eliminar')]);
            }

            $consulta->asignaciones()->delete();
            $consulta->delete();
        });

        ConsultaAuditada::dispatch($por, 'consulta_eliminada', $consulta->nombre);
    }
}
