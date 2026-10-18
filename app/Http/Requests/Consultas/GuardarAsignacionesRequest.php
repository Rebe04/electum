<?php

declare(strict_types=1);

namespace App\Http\Requests\Consultas;

use App\Enums\Rol;
use App\Models\Barrio;
use App\Models\Usuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Barrios y metas de una consulta (RF-CON-05): la tabla completa, hasta 2.000 filas. Cada fila
 * lleva un encuestador (activo o no), un barrio que exista (activo o no) y una meta entera de 0 a
 * 5.000. Los errores van en `filas`, con el mensaje de la spec; se revisan con dos consultas.
 */
final class GuardarAsignacionesRequest extends FormRequest
{
    public const int MAXIMO = 2000;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['filas' => ['present', 'array', 'max:'.self::MAXIMO]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'filas.present' => __('consultas.asignaciones.incompletas'),
            'filas.array' => __('consultas.asignaciones.incompletas'),
            'filas.max' => __('consultas.asignaciones.demasiadas'),
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('filas')) {
                return;
            }

            $filas = $this->filasLeidas();

            if (in_array(null, $filas, true)) {
                $validator->errors()->add('filas', __('consultas.asignaciones.incompletas'));

                return;
            }

            /** @var list<array{int, int, int|null}> $filas */
            if (in_array(null, array_column($filas, 2), true)) {
                $validator->errors()->add('filas', __('consultas.asignaciones.meta'));

                return;
            }

            $encuestadores = array_values(array_unique(array_column($filas, 0)));
            $barrios = array_values(array_unique(array_column($filas, 1)));

            if (Usuario::query()->whereKey($encuestadores)->deRol(Rol::Encuestador)->count() !== count($encuestadores)) {
                $validator->errors()->add('filas', __('consultas.asignaciones.no_encuestador'));
            } elseif (Barrio::query()->whereKey($barrios)->count() !== count($barrios)) {
                $validator->errors()->add('filas', __('consultas.asignaciones.sin_barrio'));
            }
        }];
    }

    /**
     * Las filas a guardar: un par encuestador–barrio repetido queda una vez, con la meta de la última.
     *
     * @return list<array{encuestador_id: int, barrio_id: int, meta: int}>
     */
    public function asignaciones(): array
    {
        $unicas = [];

        foreach ($this->filasLeidas() as $fila) {
            if ($fila === null || $fila[2] === null) {
                continue;
            }

            [$encuestador, $barrio, $meta] = $fila;
            $unicas["{$encuestador}:{$barrio}"] = ['encuestador_id' => $encuestador, 'barrio_id' => $barrio, 'meta' => $meta];
        }

        return array_values($unicas);
    }

    /**
     * Cada fila como [encuestador, barrio, meta]: null si le falta el encuestador o el barrio, y
     * meta null si no es un entero de 0 a 5.000.
     *
     * @return list<array{int, int, int|null}|null>
     */
    private function filasLeidas(): array
    {
        $filas = $this->input('filas');

        if (! is_array($filas)) {
            return [];
        }

        $id = fn (mixed $v): ?int => is_int($v) || is_string($v)
            ? (filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null)
            : null;

        return array_values(array_map(function (mixed $fila) use ($id): ?array {
            if (! is_array($fila)) {
                return null;
            }

            $encuestador = $id($fila['encuestador_id'] ?? null);
            $barrio = $id($fila['barrio_id'] ?? null);
            $meta = $fila['meta'] ?? null;
            $meta = is_int($meta) || is_string($meta) ? filter_var($meta, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 5000]]) : false;

            return $encuestador === null || $barrio === null ? null : [$encuestador, $barrio, $meta === false ? null : $meta];
        }, $filas));
    }
}
