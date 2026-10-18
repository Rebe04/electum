<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Barrio;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Filtros de Resultados, Mapa y Excel de una consulta (RF-CON-08…10): barrio (cualquiera, activo
 * o no) y fechas "desde"/"hasta" (AAAA-MM-DD, ambas incluidas, sobre la fecha local de captura).
 * Un valor inválido es un error de validación.
 */
final readonly class FiltrosConsulta
{
    public function __construct(
        public ?Barrio $barrio = null,
        public ?string $desde = null,
        public ?string $hasta = null,
    ) {}

    public static function desde(Request $request): self
    {
        $datos = $request->validate([
            'barrio' => ['nullable', 'integer', Rule::exists(Barrio::class, 'id')],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);
        $barrio = isset($datos['barrio']) ? Barrio::query()->find((int) $datos['barrio']) : null;
        $fecha = fn (string $clave): ?string => isset($datos[$clave]) && is_string($datos[$clave]) ? $datos[$clave] : null;

        return new self($barrio, $fecha('desde'), $fecha('hasta'));
    }

    /** "todos los barrios" o "barrio: X", más ", desde …" y ", hasta …" (auditoría y Excel). */
    public function describir(): string
    {
        $partes = [$this->barrio === null ? (string) __('consultas.filtros.todos') : (string) __('consultas.filtros.barrio', ['barrio' => $this->barrio->nombre])];

        if ($this->desde !== null) {
            $partes[] = (string) __('consultas.filtros.desde', ['fecha' => $this->desde]);
        }

        if ($this->hasta !== null) {
            $partes[] = (string) __('consultas.filtros.hasta', ['fecha' => $this->hasta]);
        }

        return implode(', ', $partes);
    }

    /** @return array{barrio: int|null, desde: string|null, hasta: string|null} */
    public function toArray(): array
    {
        return ['barrio' => $this->barrio?->id, 'desde' => $this->desde, 'hasta' => $this->hasta];
    }
}
