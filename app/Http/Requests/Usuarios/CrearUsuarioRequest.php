<?php

declare(strict_types=1);

namespace App\Http\Requests\Usuarios;

use App\Models\Usuario;

/** Alta individual de un usuario (RF-USU-03); el código vacío se asigna solo. */
final class CrearUsuarioRequest extends DatosUsuarioRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function usuarioEditado(): ?Usuario
    {
        return null;
    }
}
