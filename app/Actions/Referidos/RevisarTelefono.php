<?php

declare(strict_types=1);

namespace App\Actions\Referidos;

use App\Models\Referido;

/**
 * RF-REF-12: si otro registro activo (de cualquier líder) tiene el mismo teléfono con otra cédula.
 * Sin cédula, cualquiera cuenta. Al editar se excluye el propio registro. Solo dice sí o no.
 */
final class RevisarTelefono
{
    public function handle(string $telefono, ?string $cedula = null, ?int $excluir = null): bool
    {
        return Referido::query()
            ->activos()
            ->where('telefono', $telefono)
            ->when($cedula, fn ($consulta, string $valor) => $consulta->where('cedula', '<>', $valor))
            ->when($excluir, fn ($consulta, int $id) => $consulta->whereKeyNot($id))
            ->exists();
    }
}
