<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Concerns\ReglasDeClave;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cambio de la propia contraseña (RF-AUT-05). TrimStrings no recorta `current_password`,
 * `password` ni `password_confirmation`: los espacios forman parte de la contraseña.
 */
final class PasswordUpdateRequest extends FormRequest
{
    use ReglasDeClave;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [...$this->reglasClave(), 'confirmed', 'different:current_password'],
        ];
    }

    /**
     * Mensajes de la nueva contraseña, solo para este formulario: otro campo `password` (el
     * ingreso, por ejemplo) conserva los mensajes generales.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.min' => __('clave.min'),
            'password.max' => __('clave.max'),
            'password.confirmed' => __('clave.confirmed'),
            'password.different' => __('clave.different'),
            'password.password.letters' => __('clave.letras'),
            'password.regex' => __('clave.digitos'),
        ];
    }
}
