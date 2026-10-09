<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Carga en bloque de candidatos del E-14 (RF-LIS-06). Lo audita App\Listeners\AuditarListas. */
final class CandidatosAgregados
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $usuario,
        public readonly int $creados,
    ) {}
}
