<?php

declare(strict_types=1);

namespace App\Http\Requests\Almacen;

use App\Models\Insumo;
use App\Rules\NombreLibre;
use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Crear o editar un insumo (RF-ALM-03). La existencia no se escribe: la cambian los movimientos.
 */
final class GuardarInsumoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $unidad = Str::squish(Normalizador::cadena($this->input('unidad')));

        $this->merge([
            'nombre' => Str::squish(Normalizador::cadena($this->input('nombre'))),
            'unidad' => $unidad === '' ? 'unidades' : $unidad,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $insumo = $this->insumo();
        $otros = Insumo::query()->when($insumo !== null, fn ($q) => $q->whereKeyNot($insumo?->id));

        return [
            'nombre' => ['required', 'string', 'min:2', 'max:60', new NombreLibre($otros, 'almacen.insumos.repetido')],
            'unidad' => ['required', 'string', 'min:2', 'max:20'],
            'minimo_alerta' => ['required', 'integer', 'min:0', 'max:100000'],
            'activo' => [$insumo !== null ? 'required' : 'exclude', 'boolean'],
        ];
    }

    /** @return array{nombre: string, unidad: string, minimo_alerta: int, activo?: bool} */
    public function datos(): array
    {
        return [
            'nombre' => (string) $this->validated('nombre'),
            'unidad' => (string) $this->validated('unidad'),
            'minimo_alerta' => (int) $this->validated('minimo_alerta'),
            ...($this->insumo() !== null ? ['activo' => $this->boolean('activo')] : []),
        ];
    }

    /** El insumo de la URL al editar; null al crear. */
    private function insumo(): ?Insumo
    {
        $insumo = $this->route('insumo');

        return $insumo instanceof Insumo ? $insumo : null;
    }
}
