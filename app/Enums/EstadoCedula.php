<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Cédula frente a los registros activos (RF-REF-03, RF-REF-04): nunca dice quién la tiene.
 */
enum EstadoCedula: string
{
    /** Nadie la tiene. */
    case Nuevo = 'nuevo';

    /** La tienen otros líderes. */
    case Duplicado = 'duplicado';

    /** El mismo líder ya la tiene. */
    case Propio = 'propio';
}
