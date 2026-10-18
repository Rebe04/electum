<?php

declare(strict_types=1);

namespace App\Http\Requests\Listas;

use App\Support\Mapas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * RF-LIS-07: `municipio` es "Departamento/Municipio" de uno que tenga mapa de barrios o veredas.
 * Sus errores van en su propia bolsa para no mezclarse con la carga en bloque de la tarjeta.
 */
class CargarBarriosOficialesRequest extends FormRequest
{
    protected $errorBag = 'oficiales';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $conMapa = array_map(
            fn (array $m): string => "{$m['departamento']}/{$m['municipio']}",
            app(Mapas::class)->municipiosConMapa(),
        );

        return [
            'municipio' => ['required', 'string', Rule::in($conMapa)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['municipio.in' => __('listas.sin_mapa_oficial')];
    }

    /** @return array{string, string} departamento y municipio */
    public function municipio(): array
    {
        [$departamento, $municipio] = explode('/', $this->string('municipio')->toString(), 2);

        return [$departamento, $municipio];
    }
}
