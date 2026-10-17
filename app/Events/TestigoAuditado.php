<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Acción sobre un testigo (RF-TES-04…07): testigo_registrado, testigo_editado, testigo_retirado,
 * testigo_activado, testigo_eliminado, acceso_testigo_creado o clave_restablecida. Lo audita
 * App\Listeners\AuditarTestigos.
 */
final class TestigoAuditado
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly string $accion,
        public readonly string $detalle,
    ) {}
}
