<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Importación guardada (RF-IMP-06). La audita App\Listeners\AuditarImportaciones. */
final class ReferidosImportados
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $usuario,
        public readonly Usuario $lider,
        public readonly int $guardados,
        public readonly string $archivo,
        public readonly int $conError,
        public readonly int $duplicados,
        public readonly bool $duplicadosMarcados,
    ) {}
}
