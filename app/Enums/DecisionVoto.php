<?php

declare(strict_types=1);

namespace App\Enums;

/** Pregunta 3 de la consulta (RF-CON-01), en el orden en que se muestra. */
enum DecisionVoto: string
{
    case TotalmenteDecidido = 'Totalmente decidido';
    case PuedeCambiar = 'Puede cambiar';
    case NoHaDecidido = 'No ha decidido';

    /** Voto blando (RF-CON-08): "Puede cambiar" o "No ha decidido". */
    public function esBlando(): bool
    {
        return $this !== self::TotalmenteDecidido;
    }
}
