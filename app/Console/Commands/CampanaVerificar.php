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
#[Description('Verifica la configuración de la campaña (municipio predeterminado y orden alfabético español)')]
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
            $this->error(sprintf('PostgreSQL no tiene la colación "%s": instale PostgreSQL con soporte ICU (doc 09 §7).', Colacion::ES));

            return self::FAILURE;
        }

        $this->info(sprintf('Colación española: %s', Colacion::ES));

        return self::SUCCESS;
    }
}
