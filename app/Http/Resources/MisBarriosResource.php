<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Mis barrios del encuestador (RF-CON-11): la página y `GET /mis-barrios/datos` (refresco y última
 * información para usar sin señal) reciben lo mismo.
 *
 * @property-read array{consultas: array<int, array<string, mixed>>} $resource
 */
final class MisBarriosResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
