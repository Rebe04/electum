<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Acción sobre una consulta de intención de voto (RF-CON, RF-AUD-02): consulta_creada,
 * consulta_editada, consulta_cerrada, consulta_reabierta, consulta_eliminada… Lo audita
 * App\Listeners\AuditarConsultas.
 */
final class ConsultaAuditada
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly string $accion,
        public readonly string $detalle,
    ) {}
}
