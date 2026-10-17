<?php

declare(strict_types=1);

namespace App\Actions\Referidos;

use App\Enums\EstadoReferido;
use App\Models\Referido;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Descarta un registro: deja de contar en informes, pero no se borra (RF-REF-07, RN-14). La
 * auditoría la escribe App\Observers\ReferidoObserver.
 */
final class DescartarReferido
{
    /** @throws ValidationException si ya está descartado */
    public function handle(Referido $referido, string $motivo): void
    {
        DB::transaction(function () use ($referido, $motivo): void {
            // Bloquea la fila: dos descartes simultáneos no se auditan dos veces.
            $fila = Referido::query()->lockForUpdate()->findOrFail($referido->id);

            if ($fila->estado === EstadoReferido::Descartado) {
                throw ValidationException::withMessages(['estado' => __('referidos.ya_descartado')]);
            }

            $fila->update(['estado' => EstadoReferido::Descartado, 'motivo_descarte' => $motivo]);
        });
    }
}
