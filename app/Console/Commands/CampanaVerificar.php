<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\ConfiguracionInvalida;
use App\Support\MunicipioPredeterminado;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Valida la configuración de la campaña. Se ejecuta en el despliegue después de
 * `migrate --seed`: si falla, la instalación no debe quedar en servicio (RN-13).
 */
#[Signature('campana:verificar')]
#[Description('Verifica la configuración de la campaña (municipio predeterminado)')]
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

        return self::SUCCESS;
    }
}
