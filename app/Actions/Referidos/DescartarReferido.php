<?php

declare(strict_types=1);

namespace App\Actions\Referidos;

use App\Enums\EstadoReferido;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Descarta un registro: deja de contar en informes, pero no se borra (RF-REF-07, RN-14). La
 * auditoría la escribe App\Observers\ReferidoObserver.
 */
final class DescartarReferido
{
    /** @throws ValidationException si ya está descartado */
    public function handle(Usuario $por, Referido $referido, string $motivo): void
    {
        DB::transaction(function () use ($por, $referido, $motivo): void {
            // Bloquea la fila: dos descartes simultáneos no se auditan dos veces.
            $fila = Referido::query()->lockForUpdate()->findOrFail($referido->id);

            if ($fila->estado === EstadoReferido::Descartado) {
                throw ValidationException::withMessages(['estado' => __('referidos.ya_descartado')]);
            }

            // Quién y cuándo quedan también en la fila, como en el sistema base (además de la auditoría).
            $fila->update(['estado' => EstadoReferido::Descartado, 'motivo_descarte' => $motivo, 'actualizado_en' => now(), 'actualizado_por' => $por->id]);
        });
    }
}
