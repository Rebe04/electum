<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Candidato;
use App\Models\ReporteMesa;
use App\Models\Testigo;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Mis mesas (RF-DIA-02; doc 05 §5): la página `/mesas` y el JSON de `/mis-mesas` (refresco y
 * última información para sin señal).
 *
 * @property-read Testigo $resource
 */
final class MisMesasResource extends JsonResource
{
    /**
     * @param  list<int>|null  $mesas
     * @param  Collection<int, ReporteMesa>  $reportes
     * @param  Collection<int, Candidato>  $candidatos
     */
    public function __construct(Testigo $testigo, private readonly ?array $mesas, private readonly Collection $reportes, private readonly Collection $candidatos)
    {
        parent::__construct($testigo);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $testigo = $this->resource;

        return [
            'testigo' => [
                'nombre' => $testigo->nombre_completo,
                'puesto' => $testigo->puesto->nombre,
                'municipio' => $testigo->puesto->municipio->nombre,
                'responsabilidad' => $testigo->responsabilidad->nombre,
                'mesas_asignadas' => $testigo->mesas === null || $testigo->mesas === [] ? null : implode(', ', $testigo->mesas),
            ],
            'mesas' => $this->mesas,
            'reportes' => $this->reportes->map(fn (ReporteMesa $reporte): array => [
                'id' => $reporte->id,
                'mesa' => $reporte->mesa,
                'votos_urna' => $reporte->votos_urna,
                'hora' => $reporte->horaLocal(),
                'cliente_id' => $reporte->cliente_id,
            ])->all(),
            'candidatos' => $this->candidatos->map(fn (Candidato $c): array => ['id' => $c->id, 'nombre' => $c->nombre])->all(),
        ];
    }
}
