<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Enums\EstadoConsulta;
use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Cierra o reabre una consulta (RF-CON-04). Cerrar fija `cerrada_en`; reabrir la borra. Si ya
 * tenía ese estado no hace nada: un doble clic no mueve la hora del primer cierre ni se audita dos veces.
 */
final class CambiarEstadoConsulta
{
    public function handle(Usuario $por, Consulta $consulta, EstadoConsulta $estado): void
    {
        $cambio = DB::transaction(function () use ($consulta, $estado): bool {
            $actual = Consulta::query()->whereKey($consulta->id)->lockForUpdate()->firstOrFail();

            if ($actual->estado === $estado) {
                return false;
            }

            $consulta->update([
                'estado' => $estado,
                'cerrada_en' => $estado === EstadoConsulta::Cerrada ? now() : null,
            ]);

            return true;
        });

        if ($cambio) {
            ConsultaAuditada::dispatch($por, $estado === EstadoConsulta::Cerrada ? 'consulta_cerrada' : 'consulta_reabierta', $consulta->nombre);
        }
    }
}
