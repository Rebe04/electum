<?php

declare(strict_types=1);

namespace App\Enums;

// RF-AGE-04, RF-AGE-05: un evento pendiente (programada o reprogramada) termina realizado o cancelado.
enum EstadoEvento: string
{
    case Programada = 'programada';
    case Reprogramada = 'reprogramada';
    case Realizada = 'realizada';
    case Cancelada = 'cancelada';

    public function etiqueta(): string
    {
        return __("agenda.estados.{$this->value}");
    }

    public function pendiente(): bool
    {
        return $this === self::Programada || $this === self::Reprogramada;
    }

    /** @return list<string> */
    public static function pendientes(): array
    {
        return [self::Programada->value, self::Reprogramada->value];
    }
}
