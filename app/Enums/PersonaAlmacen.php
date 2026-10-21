<?php

declare(strict_types=1);

namespace App\Enums;

// RF-ALM-05: quién recibe o devuelve, según dónde se encontró su cédula.
enum PersonaAlmacen: string
{
    case Usuario = 'usuario';
    case Referido = 'referido';
    case Externa = 'externa';

    public function etiqueta(): string
    {
        return __("almacen.personas.{$this->value}");
    }
}
