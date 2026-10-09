<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Concerns\ReglasDeClave;
use App\Concerns\ReglasDePersona;

/** Expone las reglas de los traits de validación para probarlas sin un FormRequest. */
final class ReglasDePrueba
{
    use ReglasDeClave;
    use ReglasDePersona;

    /** @return array<int, mixed> */
    public function cedula(): array
    {
        return $this->reglasCedula();
    }

    /** @return array<int, mixed> */
    public function telefono(bool $requerido = true): array
    {
        return $this->reglasTelefono($requerido);
    }

    /** @return array<int, mixed> */
    public function nombre(): array
    {
        return $this->reglasNombre();
    }

    /** @return array<int, mixed> */
    public function clave(): array
    {
        return $this->reglasClave();
    }
}
