<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/**
 * Lugar de votación y barrio de una persona (RF-REF-01, RF-REF-02), compartidos por el registro
 * de referidos y la ficha del líder. Los mensajes salen de `lang/es/validation.php`.
 */
trait ReglasDeLugar
{
    /**
     * Municipio obligatorio; puesto de la lista si el municipio tiene puestos activos y, si no,
     * escrito a mano. Un puesto debe ser del municipio y estar activo, salvo que sea el actual.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function reglasLugar(mixed $municipio, ?int $puestoActual = null): array
    {
        $municipio = filter_var($municipio, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $municipio = $municipio === false ? null : $municipio;
        $conPuestos = $municipio !== null && Puesto::query()->activos()->where('municipio_id', $municipio)->exists();

        return [
            'municipio_id' => ['required', 'integer', Rule::exists(Municipio::class, 'id')],
            'puesto_id' => [
                Rule::requiredIf($conPuestos),
                'nullable',
                'integer',
                Rule::exists(Puesto::class, 'id')->where('municipio_id', $municipio ?? 0)->where(
                    fn (Builder $consulta): Builder => $consulta->where('activo', true)
                        ->when($puestoActual, fn (Builder $consulta, int $actual): Builder => $consulta->orWhere('id', $actual)),
                ),
            ],
            // Con un puesto de la lista, el texto escrito no se valida ni se guarda.
            'puesto_texto' => ['exclude_unless:puesto_id,null', Rule::requiredIf($municipio !== null && ! $conPuestos), 'nullable', 'string', 'min:3', 'max:120'],
        ];
    }

    /**
     * Barrio o vereda del municipio de votación, como el puesto: de la lista si el municipio tiene
     * barrios activos y, si no, escrito a mano. El barrio actual siempre se conserva, aunque esté
     * inactivo o sea de otro municipio: los barrios de antes de 2026-10-19 quedaron todos en el
     * municipio predeterminado, también los de registros que votan en otro.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function reglasBarrio(mixed $municipio, ?int $actual = null): array
    {
        $municipio = filter_var($municipio, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $municipio = $municipio === false ? null : $municipio;
        $conBarrios = $municipio !== null && Barrio::query()->activos()->where('municipio_id', $municipio)->exists();

        return [
            'barrio_id' => [
                Rule::requiredIf($conBarrios),
                'nullable',
                'integer',
                Rule::exists(Barrio::class, 'id')->where(
                    fn (Builder $consulta): Builder => $consulta
                        ->where(fn (Builder $delMunicipio): Builder => $delMunicipio->where('municipio_id', $municipio ?? 0)->where('activo', true))
                        ->when($actual, fn (Builder $consulta, int $id): Builder => $consulta->orWhere('id', $id)),
                ),
            ],
            // Con un barrio de la lista, el texto escrito no se valida ni se guarda.
            'barrio_texto' => ['exclude_unless:barrio_id,null', Rule::requiredIf($municipio !== null && ! $conBarrios), 'nullable', 'string', 'min:3', 'max:100'],
        ];
    }
}
