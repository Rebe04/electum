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

    /** Deja el testigo en el estado pedido; si ya lo tenía, no hace nada (un doble clic no lo invierte). */
    public function handle(Usuario $por, Testigo $testigo, bool $activo): void
    {
        $cambio = DB::transaction(function () use ($testigo, $activo): bool {
            if ((bool) Testigo::query()->whereKey($testigo->id)->lockForUpdate()->value('activo') === $activo) {
                return false;
            }

            $testigo->update(['activo' => $activo]);
            $testigo->usuario()->first()?->forceFill(['activo' => $activo])->save();

            return true;
        });

        if (! $cambio) {
            return;
        }

        if (! $activo && $testigo->usuario_id !== null) {
            $this->cerrarSesiones->handle(Usuario::query()->findOrFail($testigo->usuario_id));
        }

        TestigoAuditado::dispatch($por, $activo ? 'testigo_activado' : 'testigo_retirado', __('testigos.detalle', ['id' => $testigo->id, 'cedula' => $testigo->cedula]));
    }
}
