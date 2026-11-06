<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/** Crea una consulta abierta con sus preguntas (RF-CON-03). */
final class CrearConsulta
{
    public function __construct(private readonly GuardarPreguntas $preguntas) {}

    /** @param  array{nombre: string, preguntas: list<array{id: int|null, texto: string, opciones: list<string>, principal: bool}>, opcion_campana: string|null}  $datos */
    public function handle(Usuario $por, array $datos): Consulta
    {
        $consulta = DB::transaction(function () use ($por, $datos): Consulta {
            $consulta = Consulta::query()->create(['nombre' => $datos['nombre'], 'creada_por' => $por->id]);
            $this->preguntas->handle($consulta, $datos['preguntas'], $datos['opcion_campana']);

            return $consulta;
        });

        ConsultaAuditada::dispatch($por, 'consulta_creada', $consulta->nombre);

        return $consulta;
    }
}
