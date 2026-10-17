<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Usuario;
use Illuminate\Http\Request;

/**
 * Filtros de informes y exportaciones (RF-INF-01): municipio, barrio y puesto para todos; líder
 * para supervisores; coordinador para el admin. La búsqueda y las casillas del listado no aplican.
 * Se leen y se aplican igual que en Registros (FiltrosRegistros), solo sobre registros activos.
 */
final readonly class FiltrosInforme
{
    public function __construct(
        public ?int $municipio = null,
        public ?int $barrio = null,
        public ?int $puesto = null,
        public ?int $lider = null,
        public ?int $coordinador = null,
    ) {}

    public static function desde(Request $request, Usuario $quien): self
    {
        $leidos = FiltrosRegistros::desde($request, $quien);

        return new self($leidos->municipio, $leidos->barrio, $leidos->puesto, $leidos->lider, $leidos->coordinador);
    }

    /** Los mismos filtros para el scope `Referido::filtrar`, solo activos. */
    public function registros(): FiltrosRegistros
    {
        return new FiltrosRegistros(
            municipio: $this->municipio,
            barrio: $this->barrio,
            puesto: $this->puesto,
            lider: $this->lider,
            coordinador: $this->coordinador,
        );
    }

    /** @return array{municipio: int|null, barrio: int|null, puesto: int|null, lider: int|null, coordinador: int|null} */
    public function toArray(): array
    {
        return [
            'municipio' => $this->municipio,
            'barrio' => $this->barrio,
            'puesto' => $this->puesto,
            'lider' => $this->lider,
            'coordinador' => $this->coordinador,
        ];
    }
}
