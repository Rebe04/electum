<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\ConfiguracionInvalida;
use App\Support\Colacion;
use App\Support\MunicipioPredeterminado;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Valida la configuración de la campaña. Se ejecuta en el despliegue después de
 * `migrate --seed`: si falla, la instalación no debe quedar en servicio (RN-13).
 */
#[Signature('campana:verificar')]
#[Description('Verifica la configuración de la campaña (municipio predeterminado, orden alfabético español y cifrado de los respaldos)')]
class CampanaVerificar extends Command
{
    public function handle(): int
    {
        try {
            $municipio = MunicipioPredeterminado::municipio();
        } catch (ConfiguracionInvalida $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Municipio predeterminado: {$municipio->etiqueta}");

        // Sin la colación ICU, las listas en orden español (RF-REF-11) fallan con un error de la base.
        if (! DB::table('pg_collation')->where('collname', Colacion::ES)->exists()) {
            $this->error(sprintf('PostgreSQL no tiene la colación "%s": instale PostgreSQL con soporte ICU (doc 09 §8.3).', Colacion::ES));

            return self::FAILURE;
        }

        $this->info(sprintf('Colación española: %s', Colacion::ES));

        return $this->verificarRespaldos();
    }

    /**
     * RF-SIS-05 · MEJORA-05: los respaldos llevan datos personales (Ley 1581). Fuera del servidor
     * (Spaces) solo salen cifrados; en el servidor, sin cifrar, se advierte en producción.
     */
    private function verificarRespaldos(): int
    {
        /** @var list<string> $destinos */
        $destinos = config('backup.backup.destination.disks');
        $cifrados = filled(config('backup.backup.password'));

        if ($cifrados) {
            $this->info(sprintf('Respaldos cifrados en: %s', implode(', ', $destinos)));

            return self::SUCCESS;
        }

        if (in_array('s3', $destinos, true)) {
            $this->error('Los respaldos salen a Spaces sin cifrar: defina BACKUP_ARCHIVE_PASSWORD (doc 09 §9).');

            return self::FAILURE;
        }

        if (app()->isProduction()) {
            $this->warn('Los respaldos del servidor no se cifran: defina BACKUP_ARCHIVE_PASSWORD (doc 09 §9).');
        }

        return self::SUCCESS;
    }
}
