<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Usuarios\GenerarClaveTemporal;
use App\Enums\Rol;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Crea el usuario de soporte o restablece su contraseña (RF-AUT-10, RN-20). Al cambiar la contraseña,
 * AuthenticateSession cierra sus sesiones abiertas en su siguiente petición.
 */
#[Signature('campana:soporte {nombre=Soporte}')]
#[Description('Crea el usuario de soporte o restablece su contraseña')]
final class CampanaSoporte extends Command
{
    public const string CODIGO = 'SOPORTE';

    public const string USUARIO = 'soporte';

    public function handle(GenerarClaveTemporal $generarClave): int
    {
        $clave = $generarClave->handle();
        $soporte = Usuario::query()->where('soporte', true)->first();

        $ocupado = Usuario::query()
            ->where(fn ($q) => $q->whereRaw('lower(codigo) = lower(?)', [self::CODIGO])->orWhereRaw('lower(usuario) = lower(?)', [self::USUARIO]))
            ->when($soporte !== null, fn ($q) => $q->whereKeyNot($soporte?->id))
            ->exists();

        if ($ocupado) {
            $this->error(__('campana.soporte.ocupado', ['codigo' => self::CODIGO, 'usuario' => self::USUARIO]));

            return self::FAILURE;
        }

        if ($soporte !== null) {
            DB::transaction(function () use ($soporte, $clave): void {
                $soporte->forceFill(['password' => $clave, 'activo' => true, 'cambiar_clave' => true])->save();
                LoginRequest::desbloquear($soporte->usuario);
                Auditoria::registrar(null, 'soporte_restablecido_consola', $soporte->usuario);
            });

            $this->info(__('campana.soporte.restablecido', ['usuario' => $soporte->usuario]));
        } else {
            DB::transaction(function () use ($clave): void {
                Usuario::query()->forceCreate([
                    'codigo' => self::CODIGO,
                    'nombre' => $this->input()->string('nombre')->trim()->value() ?: 'Soporte',
                    'usuario' => self::USUARIO,
                    'password' => $clave,
                    'rol' => Rol::Admin,
                    'activo' => true,
                    'cambiar_clave' => true,
                    'soporte' => true,
                ]);
                Auditoria::registrar(null, 'soporte_creado_consola', self::USUARIO);
            });

            $this->info(__('campana.soporte.creado', ['usuario' => self::USUARIO]));
        }

        $this->line(__('campana.crear_admin.clave', ['clave' => $clave]));

        return self::SUCCESS;
    }
}
