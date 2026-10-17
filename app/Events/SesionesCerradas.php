<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Sesiones de un usuario cerradas por un administrador (RF-USU-07). Lo audita App\Listeners\AuditarUsuarios. */
final class SesionesCerradas
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly Usuario $usuario,
    ) {}
}
