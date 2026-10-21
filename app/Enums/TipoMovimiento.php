<?php

declare(strict_types=1);

namespace App\Enums;

// RF-ALM-04, RF-ALM-06: lo que entra a la bodega, lo que se entrega y lo que se devuelve.
enum TipoMovimiento: string
{
    case Entrada = 'entrada';
    case Entrega = 'entrega';
    case Devolucion = 'devolucion';

    public function etiqueta(): string
    {
        return __("almacen.tipos.{$this->value}");
    }

    /** +1 si suma a la existencia, −1 si resta. */
    public function signo(): int
    {
        return $this === self::Entrega ? -1 : 1;
    }
}
