<?php

declare(strict_types=1);

namespace App\Enums;

/** doc 04 §3 · RF-CON-04. */
enum EstadoConsulta: string
{
    case Abierta = 'abierta';
    case Cerrada = 'cerrada';
}
