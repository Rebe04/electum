<?php

declare(strict_types=1);

namespace App\Exceptions;

use InvalidArgumentException;

/** Lista de mesas inválida; el mensaje es la clave de traducción (`lang/es/mesas.php`). */
final class MesasInvalidas extends InvalidArgumentException
{
    /** @param  array<string, string|int>  $reemplazos */
    public function __construct(string $clave, public readonly array $reemplazos = [])
    {
        parent::__construct($clave);
    }
}
