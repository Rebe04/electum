<?php

declare(strict_types=1);

namespace App\Enums;

enum EstadoReferido: string
{
    case Activo = 'activo';
    case Descartado = 'descartado';
}
