<?php

declare(strict_types=1);

namespace App\Http\Requests\Listas;

use App\Support\Normalizador;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Carga en bloque de responsabilidades (RF-LIS-02), base de la de puestos y barrios: un nombre por línea.
 *
 * `nombres` llega como texto y se valida como la lista de líneas normalizadas (RN-08), sin
 * líneas en blanco y sin repetidos sin distinguir mayúsculas (queda la primera escritura).
 */
class AgregarElementosRequest extends FormRequest
{
    public const int LARGO_MAXIMO = 100;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['nombres' => self::lineas($this->input('nombres'))]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'nombres' => ['required', 'array'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['nombres.required' => __('listas.nombres_requeridos')];
    }

    /**
     * El error de un nombre largo va en `nombres` (el campo del formulario), no en `nombres.{i}`.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $largo = collect($this->nombresEscritos())->first(fn (string $nombre) => mb_strlen($nombre) > self::LARGO_MAXIMO);

            if ($largo !== null) {
                $validator->errors()->add('nombres', __('listas.nombre_largo', [
                    'max' => self::LARGO_MAXIMO,
                    'nombre' => Str::limit($largo, 40),
                ]));
            }
        }];
    }

    /** @return list<string> */
    public function nombres(): array
    {
        /** @var list<string> */
        return $this->validated('nombres');
    }

    /** @return list<string> */
    private function nombresEscritos(): array
    {
        $nombres = $this->input('nombres');

        return is_array($nombres) ? array_values(array_filter($nombres, is_string(...))) : [];
    }

    /** @return list<string> */
    private static function lineas(mixed $texto): array
    {
        $lineas = preg_split('/\R/u', Normalizador::cadena($texto)) ?: [];

        return array_values(collect($lineas)
            ->map(fn (string $linea): string => Str::squish($linea))
            ->reject(fn (string $linea): bool => $linea === '')
            ->unique(fn (string $linea): string => mb_strtolower($linea))
            ->all());
    }
}
