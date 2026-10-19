<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina una consulta sin respuestas, con sus asignaciones (RF-CON-04). Con respuestas, incluso
 * anuladas, no se elimina: se cierra.
 */
final class EliminarConsulta
{
    /** @throws ValidationException si tiene respuestas */
    public function handle(Usuario $por, Consulta $consulta): void
    {
        try {
            DB::transaction(function () use ($consulta): void {
                Consulta::query()->whereKey($consulta->id)->lockForUpdate()->firstOrFail();

                if ($consulta->tieneRespuestas()) {
                    throw ValidationException::withMessages(['consulta' => __('consultas.con_respuestas_eliminar')]);
                }

                $consulta->delete();
            });
        } catch (QueryException $e) {
            // Una respuesta que llegó en ese instante: la clave foránea lo impide.
            if ($e->getCode() !== '23503') {
                throw $e;
            }

            throw ValidationException::withMessages(['consulta' => __('consultas.con_respuestas_eliminar')]);
        }

        ConsultaAuditada::dispatch($por, 'consulta_eliminada', $consulta->nombre);
    }
}
