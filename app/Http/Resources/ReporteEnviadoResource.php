<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ReporteMesa;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Respuesta de `POST /reportes` (RF-DIA-04; doc 05 §5): 201 al crear, 200 al corregir o en un
 * reintento (`repetido`), con las alertas (a) y (b) de RF-DIA-06.
 *
 * @property-read ReporteMesa $resource
 */
final class ReporteEnviadoResource extends JsonResource
{
    public function __construct(ReporteMesa $reporte, private readonly bool $repetido = false)
    {
        parent::__construct($reporte);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'alertas' => $this->resource->alertas(),
            'repetido' => $this->when($this->repetido, true),
        ];
    }
}
