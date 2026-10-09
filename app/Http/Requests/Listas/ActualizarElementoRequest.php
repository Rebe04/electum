<?php

declare(strict_types=1);

namespace App\Http\Requests\Listas;

use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use App\Rules\NombreLibre;
use App\Support\Normalizador;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use LogicException;

/**
 * Edición de un elemento de barrios o responsabilidades (RF-LIS-03); base de puestos y
 * candidatos. Cada campo es opcional: los modales Renombrar y Mesas y los botones Desactivar y
 * ↑ ↓ envían solo el suyo.
 */
class ActualizarElementoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nombre')) {
            $this->merge(['nombre' => Str::squish(Normalizador::cadena($this->input('nombre')))]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'nombre' => ['sometimes', 'required', 'string', 'max:'.AgregarElementosRequest::LARGO_MAXIMO, new NombreLibre($this->otros())],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Elementos del mismo catálogo con los que el nombre no puede coincidir.
     *
     * @return Builder<covariant Puesto|Barrio|Responsabilidad|Candidato>
     */
    protected function otros(): Builder
    {
        $elemento = $this->elemento();

        return $elemento->newQuery()->whereKeyNot($elemento->getKey());
    }

    /** El elemento de la URL (`/barrios/{barrio}`…), ya resuelto por el *binding*. */
    protected function elemento(): Puesto|Barrio|Responsabilidad|Candidato
    {
        $elemento = Arr::first($this->route()?->parameters() ?? []);

        if (! $elemento instanceof Puesto && ! $elemento instanceof Barrio && ! $elemento instanceof Responsabilidad && ! $elemento instanceof Candidato) {
            throw new LogicException('La ruta no tiene un elemento de lista.');
        }

        return $elemento;
    }
}
