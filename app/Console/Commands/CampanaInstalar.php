<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Rol;
use App\Models\Auditoria;
use App\Models\Usuario;
use App\Services\ClaveTemporal;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Administrador inicial: se crea una sola vez y su clave se muestra una sola vez (RF-AUT-08, index.js:280).
 */
#[Signature('campana:instalar')]
#[Description('Crea el administrador inicial si no existe ninguno')]
final class CampanaInstalar extends Command
{
    public function handle(): int
    {
        if (Usuario::query()->deRol(Rol::Admin)->exists()) {
            $this->info('Ya existe un administrador. No se hizo ningún cambio.');

            return self::SUCCESS;
        }

        if (Usuario::query()->where('codigo', 'A-001')->orWhere(fn (Builder $q) => $q->porUsuario('admin'))->exists()) {
            $this->error('Ya existe una cuenta con el código A-001 o el usuario "admin". Use: php artisan campana:crear-admin');

            return self::FAILURE;
        }

        $configurada = config('campana.admin_clave_inicial');
        $clave = is_string($configurada) && $configurada !== '' ? $configurada : ClaveTemporal::generar();

        DB::transaction(function () use ($clave): void {
            Usuario::query()->create([
                'codigo' => 'A-001',
                'nombre' => 'Administrador',
                'usuario' => 'admin',
                'password' => $clave,
                'rol' => Rol::Admin,
                'activo' => true,
                'cambiar_clave' => true,
            ]);
            Auditoria::registrar(null, 'admin_inicial_creado', 'usuario admin');
        });

        $this->newLine();
        $this->line('==================================================');
        $this->line(' ADMINISTRADOR INICIAL CREADO');
        $this->line('   Usuario:    admin');
        $this->line("   Contraseña: {$clave}");
        $this->line(' Guárdela. Se pedirá cambiarla al primer ingreso.');
        $this->line('==================================================');
        $this->newLine();

        return self::SUCCESS;
    }
}
