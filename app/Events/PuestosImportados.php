<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Carga de puestos desde Excel guardada (RF-LIS-08). La audita App\Listeners\AuditarListas. */
final class PuestosImportados
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $usuario,
        public readonly int $creados,
        public readonly int $actualizados,
        public readonly string $archivo,
        public readonly int $conError,
    ) {}
}
