<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\Usuario;
use App\Queries\ResultadosConsulta;
use App\Support\FiltrosConsulta;

/**
 * Resultados de una consulta (RF-CON-08): cada vez que se ven (también en el mapa) se audita
 * `consulta_resultados_vistos` con los filtros (RN-19, D-8).
 */
final class VerResultados
{
    public function __construct(private readonly ResultadosConsulta $resultados) {}

    /**
     * @param  array{barrios: array<int, array{barrio: string, n: int}>, valores: list<array{barrio_id: int, pregunta_id: int, opcion_id: int, n: int}>}|null  $lectura  ya leída (pestaña Mapa)
     * @return array<string, mixed>
     */
    public function handle(Usuario $por, Consulta $consulta, FiltrosConsulta $filtros, ?array $lectura = null, ?int $cruce = null): array
    {
        $resultados = $this->resultados->calcular($consulta, $filtros, $lectura, $cruce);

        ConsultaAuditada::dispatch($por, 'consulta_resultados_vistos', __('consultas.resultados.detalle_vistos', [
            'nombre' => $consulta->nombre,
            'filtros' => $filtros->describir().(isset($resultados['cruce']) && $cruce !== null ? ', '.__('consultas.resultados.detalle_cruce', ['pregunta' => $resultados['cruce']['pregunta']]) : ''),
        ]));

        return $resultados;
    }
}
