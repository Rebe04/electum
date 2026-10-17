<?php

declare(strict_types=1);

namespace App\Support\Respaldos;

use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\BackupDestination\BackupCollection;
use Spatie\Backup\Tasks\Cleanup\CleanupStrategy;

/**
 * RF-SIS-05: en cada destino se conservan los `RESPALDOS_CONSERVAR` respaldos más recientes y se
 * borran los demás. El más reciente nunca se borra.
 */
final class ConservarUltimos extends CleanupStrategy
{
    public function deleteOldBackups(BackupCollection $backups): void
    {
        // La colección llega ordenada del más reciente al más antiguo.
        $backups
            ->slice(max(1, (int) config('campana.respaldos_conservar')))
            ->each(fn (Backup $respaldo) => $respaldo->delete());
    }
}
