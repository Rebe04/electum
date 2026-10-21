<?php

declare(strict_types=1);

namespace App\Http\Requests\Almacen;

use App\Actions\Almacen\BuscarPersona;
use App\Concerns\ReglasDePersona;
use App\Support\Almacen\BusquedaPersona;
use App\Support\Almacen\PersonaEnAlmacen;
use App\Support\Normalizador;
use Illuminate\Validation\Validator;

/**
 * Devolución (RF-ALM-06): de alguien que ya recibió, buscado por su cédula. Lo que puede devolver
 * de cada insumo lo revisa la acción.
 */
final class GuardarDevolucionRequest extends DatosMovimientoRequest
{
    use ReglasDePersona;

    private ?PersonaEnAlmacen $persona = null;

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['cedula' => Normalizador::cedula($this->input('cedula'))]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'cedula' => $this->reglasCedula()];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            if ($validator->errors()->has('cedula')) {
                return;
            }

            $this->persona = app(BuscarPersona::class)->handle((string) $this->input('cedula'));

            if ($this->persona === null) {
                $validator->errors()->add('cedula', __('almacen.nada_por_devolver'));
            }
        }];
    }

    public function persona(): PersonaEnAlmacen
    {
        return $this->persona ?? throw new \LogicException('La persona se busca al validar.');
    }

    /** Un error vuelve a la pantalla con la persona buscada (su marca), sin depender de la URL anterior. */
    protected function getRedirectUrl(): string
    {
        return BusquedaPersona::url($this->session(), BusquedaPersona::DEVOLUCION);
    }
}
