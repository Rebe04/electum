<?php

declare(strict_types=1);

namespace App\Support\Respaldos;

use RuntimeException;
use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\BackupDestination\BackupCollection;
use Spatie\Backup\Tasks\Cleanup\CleanupStrategy;

/**
 * RF-SIS-05: en cada destino se conservan los `RESPALDOS_CONSERVAR` respaldos más recientes y se
 * borran los demás; en el disco del propio servidor (`respaldos`), solo `RESPALDOS_CONSERVAR_LOCAL`
 * (cada respaldo trae todas las fotos: con miles de E-14, 30 copias llenarían el disco). El más
 * reciente nunca se borra.
 */
final class ConservarUltimos extends CleanupStrategy
{
    public function deleteOldBackups(BackupCollection $backups): void
    {
        // La colección llega ordenada del más reciente al más antiguo.
        $conservar = $this->backupDestination()->diskName() === 'respaldos'
            ? config('campana.respaldos_conservar_local')
            : config('campana.respaldos_conservar');

        $backups
            ->slice(max(1, (int) $conservar))
            ->each(function (Backup $respaldo): void {
                $respaldo->delete();

                // El paquete solo lo anota en el log: así backup:clean falla y avisa (CleanupHasFailed).
                if ($respaldo->exists()) {
                    throw new RuntimeException("No se pudo borrar el respaldo {$respaldo->path()}.");
                }
            });
    }
}
