<?php

declare(strict_types=1);

namespace App\Enums;

/** Estado de una respuesta que el servidor no pudo contar (RF-CON-13). */
enum EstadoRevision: string
{
    case PorRevisar = 'por_revisar';
    case Aceptada = 'aceptada';
    case Descartada = 'descartada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::PorRevisar => 'Por revisar',
            self::Aceptada => 'Aceptada',
            self::Descartada => 'Descartada',
        };
    }
}
