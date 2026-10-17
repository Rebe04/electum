<?php

declare(strict_types=1);

namespace App\Actions\Usuarios;

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Borra las sesiones guardadas de un usuario (RF-USU-05 al desactivar, RF-USU-06, RF-USU-07):
 * una cuenta reactivada no revive dispositivos antiguos.
 */
final class CerrarSesiones
{
    /** @return int sesiones borradas */
    public function handle(Usuario $usuario, ?string $exceptoSesion = null): int
    {
        return DB::table('sessions')
            ->where('user_id', $usuario->id)
            ->when($exceptoSesion !== null, fn ($q) => $q->where('id', '!=', $exceptoSesion))
            ->delete();
    }
}
