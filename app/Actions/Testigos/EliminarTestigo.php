<?php

declare(strict_types=1);

namespace App\Actions\Testigos;

use App\Actions\Usuarios\CerrarSesiones;
use App\Events\TestigoAuditado;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elimina un testigo (RF-TES-07, admin). Con reportes no se elimina (se retira). Su usuario queda
 * inactivo y sin sesiones (nada se borra si tiene registros asociados).
 */
final class EliminarTestigo
{
    public function __construct(private readonly CerrarSesiones $cerrarSesiones) {}

    /** @throws ValidationException si ya envió reportes */
    public function handle(Usuario $por, Testigo $testigo): void
    {
        $detalle = __('testigos.detalle', ['id' => $testigo->id, 'cedula' => $testigo->cedula]);

        $usuario = DB::transaction(function () use ($testigo): ?Usuario {
            Testigo::query()->whereKey($testigo->id)->lockForUpdate()->firstOrFail();

            if ($testigo->reportes()->exists()) {
                throw ValidationException::withMessages(['testigo' => __('testigos.con_reportes')]);
            }

            $usuario = $testigo->usuario()->first();
            $usuario?->forceFill(['activo' => false])->save();
            $testigo->delete();

            return $usuario;
        });

        if ($usuario !== null) {
            $this->cerrarSesiones->handle($usuario);
        }

        TestigoAuditado::dispatch($por, 'testigo_eliminado', $detalle);
    }
}
