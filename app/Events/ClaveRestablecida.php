<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Contraseña restablecida desde Usuarios (RF-USU-06). Lo audita App\Listeners\AuditarUsuarios. */
final class ClaveRestablecida
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly Usuario $usuario,
    ) {}
}
