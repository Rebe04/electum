<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** La base del sistema anterior no se puede importar (RF-SIS-09); el mensaje ya viene traducido. */
final class LegadoInvalido extends RuntimeException
{
    /** @param  array<string, string|int>  $reemplazos */
    public static function por(string $clave, array $reemplazos = []): self
    {
        return new self(__('legado.error.'.$clave, $reemplazos));
    }
}
