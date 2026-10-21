<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Usuarios\GenerarClaveTemporal;
use App\Actions\Usuarios\GenerarCodigo;
use App\Enums\Rol;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Crea un administrador o restablece su contraseña (RF-AUT-09). Al cambiar la contraseña,
 * AuthenticateSession cierra las sesiones abiertas de esa cuenta en su siguiente petición.
 */
#[Signature('campana:crear-admin {usuario=admin} {nombre=Administrador}')]
#[Description('Crea un administrador o restablece su contraseña')]
final class CampanaCrearAdmin extends Command
{
    public function handle(GenerarClaveTemporal $generarClave, GenerarCodigo $generarCodigo): int
    {
        $usuario = $this->input()->string('usuario')->trim()->value() ?: 'admin';
        $nombre = $this->input()->string('nombre')->trim()->value() ?: 'Administrador';
        $clave = $generarClave->handle();

        $existente = Usuario::query()->porUsuario($usuario)->first();

        if ($existente !== null) {
            DB::transaction(function () use ($existente, $clave, $usuario): void {
                $existente->forceFill([
                    'password' => $clave,
                    'rol' => Rol::Admin,
                    'activo' => true,
                    'cambiar_clave' => true,
                    'coordinador_id' => null,
                ])->save();
                LoginRequest::desbloquear($existente->usuario);
                Auditoria::registrar(null, 'admin_restablecido_consola', $usuario);
            });

            $this->info(__('campana.crear_admin.restablecido', ['usuario' => $usuario]));
        } else {
            $codigo = $generarCodigo->handle(Rol::Admin);

            DB::transaction(function () use ($codigo, $nombre, $usuario, $clave): void {
                Usuario::query()->create([
                    'codigo' => $codigo,
                    'nombre' => $nombre,
                    'usuario' => $usuario,
                    'password' => $clave,
                    'rol' => Rol::Admin,
                    'activo' => true,
                    'cambiar_clave' => true,
                ]);
                Auditoria::registrar(null, 'admin_creado_consola', $usuario);
            });

            $this->info(__('campana.crear_admin.creado', ['usuario' => $usuario, 'codigo' => $codigo]));
        }

        $this->line(__('campana.crear_admin.clave', ['clave' => $clave]));

        return self::SUCCESS;
    }
}
