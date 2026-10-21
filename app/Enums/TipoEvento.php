<?php

declare(strict_types=1);

namespace App\Enums;

// RF-AGE-03: tipos de evento de la agenda.
enum TipoEvento: string
{
    case Reunion = 'reunion';
    case Recorrido = 'recorrido';
    case EventoPublico = 'evento_publico';
    case Medios = 'medios';
    case Institucional = 'institucional';

    public function etiqueta(): string
    {
        return __("agenda.tipos.{$this->value}");
    }
}
