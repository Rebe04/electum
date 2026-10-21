<?php

declare(strict_types=1);

namespace App\Enums;

// RF-AGE-03.
enum PrioridadEvento: string
{
    case Baja = 'baja';
    case Normal = 'normal';
    case Alta = 'alta';

    public function etiqueta(): string
    {
        return __("agenda.prioridades.{$this->value}");
    }
}
