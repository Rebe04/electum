<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sin reglas: Acceso::cambiarClave valida en el orden del legado (primero la actual).
 * "repetir" solo se compara en el cliente (app.js:198).
 */
final class CambioClaveRequest extends FormRequest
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

    public function actual(): string
    {
        return Normalizador::cadena($this->input('actual'));
    }

    public function nueva(): string
    {
        return Normalizador::cadena($this->input('nueva'));
    }
}
