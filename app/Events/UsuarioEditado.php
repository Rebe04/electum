<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Edición de un usuario con el detalle de sus cambios (RF-USU-05). Lo audita App\Listeners\AuditarUsuarios. */
final class UsuarioEditado
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly string $detalle,
    ) {}
}
