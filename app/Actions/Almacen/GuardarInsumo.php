<?php

declare(strict_types=1);

namespace App\Actions\Almacen;

use App\Events\AlmacenAuditado;
use App\Models\Insumo;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Crea o edita un insumo (RF-ALM-03) y lo audita: `insumo_creado` "{nombre}" o `insumo_editado`
 * "{nombre}: campo: antes → después; …" (formato de RF-USU-05).
 */
final class GuardarInsumo
{
    private const array CAMPOS = ['nombre', 'unidad', 'minimo_alerta', 'activo'];

    /** @param  array{nombre: string, unidad: string, minimo_alerta: int, activo?: bool}  $datos */
    public function handle(Usuario $quien, ?Insumo $insumo, array $datos): Insumo
    {
        return DB::transaction(function () use ($quien, $insumo, $datos): Insumo {
            if ($insumo === null) {
                $insumo = Insumo::query()->create($datos);
                AlmacenAuditado::dispatch($quien, 'insumo_creado', $insumo->nombre);

                return $insumo;
            }

            $antes = $this->resumen($insumo);
            $insumo->fill($datos)->save();
            AlmacenAuditado::dispatch($quien, 'insumo_editado', $this->detalle($antes, $this->resumen($insumo)));

            return $insumo;
        });
    }

    /** @return array<string, string> */
    private function resumen(Insumo $insumo): array
    {
        return [
            'nombre' => $insumo->nombre,
            'unidad' => $insumo->unidad,
            'minimo_alerta' => (string) $insumo->minimo_alerta,
            'activo' => __($insumo->activo ? 'almacen.insumos.activo' : 'almacen.insumos.inactivo'),
        ];
    }

    /**
     * @param  array<string, string>  $antes
     * @param  array<string, string>  $despues
     */
    private function detalle(array $antes, array $despues): string
    {
        $cambios = [];

        foreach (self::CAMPOS as $campo) {
            if ($antes[$campo] !== $despues[$campo]) {
                $cambios[] = __("almacen.insumos.campos.{$campo}").": {$antes[$campo]} → {$despues[$campo]}";
            }
        }

        return $cambios === []
            ? __('almacen.insumos.sin_cambios', ['nombre' => $antes['nombre']])
            : "{$antes['nombre']}: ".implode('; ', $cambios);
    }
}
