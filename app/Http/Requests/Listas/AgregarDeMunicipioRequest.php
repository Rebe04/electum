<?php

declare(strict_types=1);

namespace App\Http\Requests\Listas;

use App\Models\Municipio;
use App\Support\MunicipioPredeterminado;
use Illuminate\Validation\Rule;

/**
 * Carga en bloque de puestos o barrios (RF-LIS-02), que son de un municipio. Si la petición no trae
 * `municipio_id`, van al municipio predeterminado (RN-13); si lo trae vacío (departamento elegido
 * sin municipio), es un error.
 */
final class AgregarDeMunicipioRequest extends AgregarElementosRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (! $this->has('municipio_id')) {
            $this->merge(['municipio_id' => MunicipioPredeterminado::id()]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'municipio_id' => ['required', 'integer', Rule::exists(Municipio::class, 'id')],
        ];
    }
}
