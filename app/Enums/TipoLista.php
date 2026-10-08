<?php

declare(strict_types=1);

namespace App\Enums;

enum TipoLista: string
{
    case Puesto = 'puesto';
    case Barrio = 'barrio';
    case Responsabilidad = 'responsabilidad';
}
