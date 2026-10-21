<?php

declare(strict_types=1);

namespace App\Http\Requests\Almacen;

use App\Models\Insumo;
use App\Support\FechaLocal;
use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Lo común de entradas, entregas y devoluciones (RF-ALM-04, RF-ALM-06): fecha local no futura,
 * acta y nota opcionales y de 1 a 30 líneas sin repetir insumo. Las existencias y lo que tiene
 * cada persona los revisa la acción, con los insumos bloqueados.
 */
abstract class DatosMovimientoRequest extends FormRequest
{
    public const int MAXIMO_LINEAS = 30;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $texto = fn (string $campo): ?string => ($valor = Str::squish(Normalizador::cadena($this->input($campo)))) === '' ? null : $valor;

        $this->merge(['acta' => $texto('acta'), 'nota' => $texto('nota')]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.FechaLocal::hoy()],
            'acta' => ['nullable', 'string', 'max:40'],
            'nota' => ['nullable', 'string', 'max:300'],
            'lineas' => ['required', 'array', 'min:1', 'max:'.self::MAXIMO_LINEAS],
            'lineas.*' => ['array:insumo_id,cantidad'],
            'lineas.*.insumo_id' => ['required', 'integer', 'exists:insumos,id'],
            'lineas.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['fecha.before_or_equal' => __('almacen.fecha_futura')];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $vistos = [];

            foreach ($this->lineas() as $i => $linea) {
                if (isset($vistos[$linea['insumo_id']])) {
                    $nombre = Insumo::query()->whereKey($linea['insumo_id'])->value('nombre');
                    $validator->errors()->add("lineas.{$i}.insumo_id", __('almacen.lineas.repetido', ['insumo' => $nombre]));
                }

                $vistos[$linea['insumo_id']] = true;
            }
        }];
    }

    /** @return array{fecha: string, acta: string|null, nota: string|null, lineas: list<array{insumo_id: int, cantidad: int}>} */
    public function datos(): array
    {
        return [
            'fecha' => (string) $this->validated('fecha'),
            'acta' => is_string($acta = $this->validated('acta')) ? $acta : null,
            'nota' => is_string($nota = $this->validated('nota')) ? $nota : null,
            'lineas' => $this->lineas(),
        ];
    }

    /** @return list<array{insumo_id: int, cantidad: int}> */
    private function lineas(): array
    {
        $lineas = $this->input('lineas');

        return array_values(array_map(fn (mixed $l): array => [
            'insumo_id' => (int) (is_array($l) ? ($l['insumo_id'] ?? 0) : 0),
            'cantidad' => (int) (is_array($l) ? ($l['cantidad'] ?? 0) : 0),
        ], is_array($lineas) ? $lineas : []));
    }
}
