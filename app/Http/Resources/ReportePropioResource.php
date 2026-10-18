<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ReporteMesa;
use App\Models\ReporteVoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * El reporte del propio testigo para una mesa (RF-DIA-03): sin la foto ni los ids internos.
 *
 * @property-read ReporteMesa $resource
 */
final class ReportePropioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $reporte = $this->resource;

        return [
            'id' => $reporte->id,
            'puesto_id' => $reporte->puesto_id,
            'mesa' => $reporte->mesa,
            'sufragantes' => $reporte->sufragantes,
            'votos_urna' => $reporte->votos_urna,
            'blanco' => $reporte->blanco,
            'nulos' => $reporte->nulos,
            'no_marcados' => $reporte->no_marcados,
            'observaciones' => $reporte->observaciones,
            'cliente_id' => $reporte->cliente_id,
            'creado_en' => $reporte->creado_en->toIso8601String(),
            'actualizado_en' => $reporte->actualizado_en?->toIso8601String(),
            'hora' => $reporte->horaLocal(),
            'votos' => $reporte->votos->map(fn (ReporteVoto $v): array => ['candidato_id' => $v->candidato_id, 'votos' => $v->votos])->all(),
        ];
    }
}
