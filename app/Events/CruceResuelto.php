<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Cruce de duplicados resuelto (RF-DUP-02). Lo audita App\Listeners\AuditarDuplicados. */
final class CruceResuelto
{
    use Dispatchable;

    /** @param  list<int>  $descartados  ids de los registros descartados, de menor a mayor */
    public function __construct(
        public readonly Usuario $usuario,
        public readonly string $cedula,
        public readonly string $motivo,
        public readonly array $descartados,
    ) {}
}
