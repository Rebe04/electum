<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Usuario;
use App\Services\ClaveTemporal;
use App\Services\Codigos;
use App\Services\Sesiones;
use App\Support\Normalizador;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Crea un administrador o restablece su contraseña (RF-AUT-09, scripts/crear-admin.js).
 */
#[Signature('campana:crear-admin {usuario=admin} {nombre=Administrador}')]
#[Description('Crea un administrador o restablece su contraseña')]
final class CampanaCrearAdmin extends Command
{
    public function handle(): int
    {
        $usuario = trim(Normalizador::cadena($this->argument('usuario'))) ?: 'admin';
        $nombre = trim(Normalizador::cadena($this->argument('nombre'))) ?: 'Administrador';
        $clave = ClaveTemporal::generar();

        $existente = Usuario::query()->porUsuario($usuario)->first();

        if ($existente !== null) {
            DB::transaction(function () use ($existente, $clave, $usuario): void {
                $existente->forceFill([
                    'password' => $clave,
                    'rol' => Rol::Admin,
                    'activo' => true,
                    'cambiar_clave' => true,
                    'intentos_fallidos' => 0,
                    'bloqueado_hasta' => null,
                    'coordinador_id' => null,
                ])->save();
                Sesiones::cerrarDe($existente);
                Auditoria::registrar(null, 'admin_restablecido_consola', $usuario);
            });

            $this->info("Contraseña restablecida para \"{$usuario}\" (ahora es administrador).");
        } else {
            $codigo = Codigos::siguiente(Rol::Admin);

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

            $this->info("Administrador \"{$usuario}\" creado con código {$codigo}.");
        }

        $this->line("Contraseña temporal: {$clave}");
        $this->line('Se pedirá cambiarla al primer ingreso.');

        return self::SUCCESS;
    }
}
