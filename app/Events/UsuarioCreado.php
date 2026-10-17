<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Alta individual de un usuario (RF-USU-03). Lo audita App\Listeners\AuditarUsuarios. */
final class UsuarioCreado
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly Usuario $usuario,
    ) {}
}
