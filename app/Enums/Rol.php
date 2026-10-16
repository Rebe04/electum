<?php

declare(strict_types=1);

namespace App\Enums;

// doc 04 §3: prefijo del código de cada rol y roles supervisores.
enum Rol: string
{
    case Admin = 'admin';
    case Coordinador = 'coordinador';
    case Lider = 'lider';
    case Testigo = 'testigo';
    case Encuestador = 'encuestador';

    public function prefijo(): string
    {
        return match ($this) {
            self::Lider => 'L',
            self::Coordinador => 'C',
            self::Admin => 'A',
            self::Testigo => 'T',
            self::Encuestador => 'E',
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Coordinador => 'Coordinador',
            self::Lider => 'Líder',
            self::Testigo => 'Testigo',
            self::Encuestador => 'Encuestador',
        };
    }

    public function esSupervisor(): bool
    {
        return $this === self::Admin || $this === self::Coordinador;
    }
}
