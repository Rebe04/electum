<?php

declare(strict_types=1);

namespace App\Actions\Referidos;

use App\Enums\EstadoCedula;
use App\Enums\EstadoReferido;
use App\Models\Referido;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Restaura un registro descartado (RF-REF-08). No se puede si su líder ya tiene otro registro
 * activo con esa cédula; el índice único parcial (líder, cédula) lo respalda ante una carrera.
 * La auditoría la escribe App\Observers\ReferidoObserver.
 */
final class RestaurarReferido
{
    public function __construct(private readonly RevisarCedula $revisarCedula) {}

    /** @throws ValidationException si ya está activo o choca con otro registro del líder */
    public function handle(Referido $referido): void
    {
        try {
            DB::transaction(function () use ($referido): void {
                $fila = Referido::query()->lockForUpdate()->findOrFail($referido->id);

                if ($fila->estado === EstadoReferido::Activo) {
                    throw ValidationException::withMessages(['estado' => __('referidos.ya_activo')]);
                }

                if ($this->revisarCedula->handle($fila->cedula, $fila->lider_id, $fila->id) === EstadoCedula::Propio) {
                    throw ValidationException::withMessages(['cedula' => __('referidos.restaurar_conflicto')]);
                }

                $fila->update(['estado' => EstadoReferido::Activo, 'motivo_descarte' => null]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['cedula' => __('referidos.restaurar_conflicto')]);
        }
    }
}
