<?php

declare(strict_types=1);

namespace App\Actions\Testigos;

use App\Actions\Usuarios\CerrarSesiones;
use App\Events\TestigoAuditado;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Retira o reactiva un testigo (RF-TES-05). Su usuario sigue el mismo estado y, al retirarlo, se
 * cierran sus sesiones al instante.
 */
final class CambiarEstadoTestigo
{
    public function __construct(private readonly CerrarSesiones $cerrarSesiones) {}

    /** @return bool el nuevo estado (activo) */
    public function handle(Usuario $por, Testigo $testigo): bool
    {
        $activo = DB::transaction(function () use ($testigo): bool {
            $activo = ! Testigo::query()->whereKey($testigo->id)->lockForUpdate()->value('activo');
            $testigo->update(['activo' => $activo]);
            $testigo->usuario()->first()?->forceFill(['activo' => $activo])->save();

            return $activo;
        });

        if (! $activo && $testigo->usuario_id !== null) {
            $this->cerrarSesiones->handle(Usuario::query()->findOrFail($testigo->usuario_id));
        }

        TestigoAuditado::dispatch($por, $activo ? 'testigo_activado' : 'testigo_retirado', __('testigos.detalle', ['id' => $testigo->id, 'cedula' => $testigo->cedula]));

        return $activo;
    }
}
