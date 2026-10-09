<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sin reglas: como el legado, un campo vacío es solo un ingreso fallido (auth.js:104).
 */
final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function usuarioTexto(): string
    {
        return Normalizador::cadena($this->input('usuario'));
    }

    public function clave(): string
    {
        return Normalizador::cadena($this->input('clave'));
    }
}
