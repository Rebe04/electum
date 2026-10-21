<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\TipoMovimiento;
use Illuminate\Http\Request;

/**
 * Filtros de Movimientos y de su Excel (RF-ALM-07, RF-ALM-08): tipo, insumo, fechas y cédula
 * exacta. Un valor inválido se ignora; "Hasta" anterior a "Desde" es un error (RangoFechas).
 */
final readonly class FiltrosMovimientos
{
    public function __construct(
        public ?TipoMovimiento $tipo = null,
        public ?int $insumo = null,
        public ?string $desde = null,
        public ?string $hasta = null,
        public ?string $cedula = null,
    ) {}

    public static function desde(Request $request): self
    {
        $fecha = function (string $campo) use ($request): ?string {
            $valor = $request->query($campo);

            return is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1 && checkdate((int) substr($valor, 5, 2), (int) substr($valor, 8, 2), (int) substr($valor, 0, 4))
                ? $valor : null;
        };
        $insumo = filter_var($request->query('insumo'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $cedula = Normalizador::cedula($request->query('cedula'));
        $tipo = $request->query('tipo');
        RangoFechas::exigirOrden($fecha('desde'), $fecha('hasta'));

        return new self(
            tipo: is_string($tipo) ? TipoMovimiento::tryFrom($tipo) : null,
            insumo: $insumo === false ? null : $insumo,
            desde: $fecha('desde'),
            hasta: $fecha('hasta'),
            cedula: preg_match('/^\d{3,11}$/', $cedula) === 1 ? $cedula : null,
        );
    }

    /** @return array{tipo: string|null, insumo: int|null, desde: string|null, hasta: string|null, cedula: string|null} */
    public function toArray(): array
    {
        return ['tipo' => $this->tipo?->value, 'insumo' => $this->insumo, 'desde' => $this->desde, 'hasta' => $this->hasta, 'cedula' => $this->cedula];
    }

    /** Para la auditoría de la descarga: "tipo: entrega, desde 2026-10-01" o "sin filtros". */
    public function describir(): string
    {
        $partes = array_filter([
            $this->tipo === null ? null : "tipo: {$this->tipo->value}",
            $this->insumo === null ? null : "insumo: {$this->insumo}",
            $this->desde === null ? null : "desde {$this->desde}",
            $this->hasta === null ? null : "hasta {$this->hasta}",
            $this->cedula === null ? null : "cédula {$this->cedula}",
        ]);

        return $partes === [] ? __('almacen.auditoria.sin_filtros') : implode(', ', $partes);
    }
}
