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
}
