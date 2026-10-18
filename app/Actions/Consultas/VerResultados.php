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
     * @param  list<array{barrio_id: int, barrio: string, intencion: string, segunda: string, decision: string, problema: string, edad: string, n: int}>|null  $tuplas  ya leídas (pestaña Mapa)
     * @return array<string, mixed>
     */
    public function handle(Usuario $por, Consulta $consulta, FiltrosConsulta $filtros, ?array $tuplas = null): array
    {
        $resultados = $this->resultados->calcular($consulta, $filtros, $tuplas);

        ConsultaAuditada::dispatch($por, 'consulta_resultados_vistos', __('consultas.resultados.detalle_vistos', [
            'nombre' => $consulta->nombre,
            'filtros' => $filtros->describir(),
        ]));

        return $resultados;
    }
}
