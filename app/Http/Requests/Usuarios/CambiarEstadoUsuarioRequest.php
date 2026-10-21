<?php

declare(strict_types=1);

namespace App\Http\Requests\Usuarios;

use Illuminate\Foundation\Http\FormRequest;

/** Activar o desactivar a otro administrador (RF-USU-09). La autorización la da `can:cambiarEstado,usuario`. */
final class CambiarEstadoUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['activo' => ['required', 'boolean']];
    }
}
