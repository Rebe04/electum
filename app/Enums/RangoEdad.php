<?php

declare(strict_types=1);

namespace App\Enums;

/** Pregunta 5 de la consulta (RF-CON-01), en el orden en que se muestra. */
enum RangoEdad: string
{
    case De18A29 = '18–29';
    case De30A44 = '30–44';
    case De45A59 = '45–59';
    case De60OMas = '60 o más';
}
