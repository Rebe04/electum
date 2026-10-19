<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Reemplaza todas las asignaciones de una consulta (RF-CON-05). Quitar una asignación no borra
 * sus respuestas: siguen contando en los resultados.
 */
final class GuardarAsignaciones
{
    /** @param  list<array{encuestador_id: int, barrio_id: int, meta: int}>  $asignaciones */
    public function handle(Usuario $por, Consulta $consulta, array $asignaciones): void
    {
        DB::transaction(function () use ($consulta, $asignaciones): void {
            Consulta::query()->whereKey($consulta->id)->lockForUpdate()->firstOrFail();
            ConsultaAsignacion::query()->where('consulta_id', $consulta->id)->delete();

            foreach (array_chunk($asignaciones, 500) as $lote) {
                ConsultaAsignacion::query()->insert(array_map(
                    fn (array $a): array => [...$a, 'consulta_id' => $consulta->id],
                    $lote,
                ));
            }
        });

        ConsultaAuditada::dispatch($por, 'consulta_asignaciones', __('consultas.asignaciones.detalle', [
            'nombre' => $consulta->nombre,
            'n' => count($asignaciones),
        ]));
    }
}
