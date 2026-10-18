<?php

declare(strict_types=1);

namespace App\Exceptions;

use InvalidArgumentException;

/** Trazado de mapa que no cumple doc 04 §7.2. El motivo es la clave del texto en `mapas.trazado`. */
class TrazadoInvalido extends InvalidArgumentException
{
    /** @param  array<string, string>  $datos */
    public function __construct(public readonly string $motivo, public readonly array $datos = [])
    {
        parent::__construct("Trazado inválido: {$motivo}");
    }
}
