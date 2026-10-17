<?php

declare(strict_types=1);

namespace App\Actions\Referidos;

use App\Enums\EstadoCedula;
use App\Models\Referido;

/**
 * Estado de una cédula frente a los registros activos, visto desde un líder (RF-REF-03,
 * RF-REF-04). Al editar se excluye el propio registro.
 */
final class RevisarCedula
{
    public function handle(string $cedula, int $liderId, ?int $excluir = null): EstadoCedula
    {
        $lideres = Referido::query()
            ->activos()
            ->where('cedula', $cedula)
            ->when($excluir, fn ($consulta, int $id) => $consulta->whereKeyNot($id))
            ->distinct()
            ->pluck('lider_id');

        return match (true) {
            $lideres->contains($liderId) => EstadoCedula::Propio,
            $lideres->isNotEmpty() => EstadoCedula::Duplicado,
            default => EstadoCedula::Nuevo,
        };
    }
}
