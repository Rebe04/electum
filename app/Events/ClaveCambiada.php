<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Un usuario cambió su propia contraseña (RF-AUT-05). Lo audita App\Listeners\AuditarAcceso. */
final class ClaveCambiada
{
    use Dispatchable;

    public function __construct(public readonly Usuario $usuario) {}
}
