<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Enums\EstadoConsulta;
use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\Usuario;

/**
 * Devuelve una consulta eliminada a la que le llegaron respuestas guardadas (RF-CON-04): vuelve
 * cerrada y sin asignaciones, y sus respuestas por revisar se atienden en su Trabajo de campo.
 */
final class RestaurarConsulta
{
    public function handle(Usuario $por, Consulta $consulta): void
    {
        // Una consulta viva no se toca: un formulario viejo o un doble clic no la pueden cerrar.
        abort_unless($consulta->trashed(), 404);

        $consulta->restore();
        $consulta->update(['estado' => EstadoConsulta::Cerrada, 'cerrada_en' => $consulta->cerrada_en ?? now()]);

        ConsultaAuditada::dispatch($por, 'consulta_restaurada', $consulta->nombre);
    }
}
