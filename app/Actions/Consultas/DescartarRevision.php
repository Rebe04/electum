<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Enums\EstadoRevision;
use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\ConsultaRevision;
use App\Models\Usuario;
use Illuminate\Validation\ValidationException;

/** Descarta una respuesta por revisar con su motivo (RF-CON-13): no se borra y sigue en el Excel. */
final class DescartarRevision
{
    /** @throws ValidationException si ya se revisó */
    public function handle(Usuario $por, Consulta $consulta, ConsultaRevision $revision, string $motivo): void
    {
        abort_if($revision->consulta_id !== $consulta->id, 404);

        $descartadas = ConsultaRevision::query()->whereKey($revision->id)->porRevisar()->update([
            'estado' => EstadoRevision::Descartada, 'motivo_descarte' => $motivo, 'revisada_por' => $por->id, 'revisada_en' => now(),
        ]);

        if ($descartadas === 0) {
            throw ValidationException::withMessages(['revision' => __('consultas.revision.ya_revisada')]);
        }

        ConsultaAuditada::dispatch($por, 'consulta_revision_descartada', __('consultas.revision.detalle_descartada', [
            'nombre' => $consulta->nombre, 'id' => $revision->id, 'motivo' => $motivo,
        ]));
    }
}
