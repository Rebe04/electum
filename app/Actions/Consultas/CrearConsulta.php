<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\Usuario;

/** Crea una consulta abierta (RF-CON-03). */
final class CrearConsulta
{
    /** @param  array{nombre: string, candidatos: list<string>, problemas: list<string>, candidato_propio: string|null}  $datos */
    public function handle(Usuario $por, array $datos): Consulta
    {
        $consulta = Consulta::query()->create([...$datos, 'creada_por' => $por->id]);

        ConsultaAuditada::dispatch($por, 'consulta_creada', $consulta->nombre);

        return $consulta;
    }
}
