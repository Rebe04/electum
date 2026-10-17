<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Carga masiva de usuarios (RF-USU-04). Lo audita App\Listeners\AuditarUsuarios. */
final class UsuariosImportados
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly int $cantidad,
    ) {}
}
