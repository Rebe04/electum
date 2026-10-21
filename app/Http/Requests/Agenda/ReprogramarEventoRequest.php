<?php

declare(strict_types=1);

namespace App\Http\Requests\Agenda;

use Illuminate\Foundation\Http\FormRequest;

/** Nueva fecha y hora de un evento (RF-AGE-04). */
final class ReprogramarEventoRequest extends FormRequest
{
    use ReglasDeHorario;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [...$this->reglasHorario(), 'confirmar_cruce' => ['boolean']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->mensajesHorario();
    }

    public function confirmaCruce(): bool
    {
        return $this->boolean('confirmar_cruce');
    }
}
