<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Cambio en la ficha de un líder (RF-FIC-03, RF-FIC-04): `ficha_actualizada`, `foto_lider` o
 * `foto_lider_eliminada`. Lo audita App\Listeners\AuditarUsuarios con el código del líder.
 */
final class FichaModificada
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly Usuario $lider,
        public readonly string $accion,
    ) {}
}
