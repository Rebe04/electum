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
    case Almacenista = 'almacenista';

    public function prefijo(): string
    {
        return match ($this) {
            self::Lider => 'L',
            self::Coordinador => 'C',
            self::Admin => 'A',
            self::Testigo => 'T',
            self::Encuestador => 'E',
            self::Almacenista => 'ALM',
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
            self::Almacenista => 'Almacenista',
        };
    }

    /**
     * Roles que nunca tienen referidos a su nombre (RN-16, RN-18, RN-21): no salen como líderes en
     * los filtros.
     *
     * @return list<string>
     */
    public static function sinRegistros(): array
    {
        return [self::Testigo->value, self::Encuestador->value, self::Almacenista->value];
    }

    public function esSupervisor(): bool
    {
        return $this === self::Admin || $this === self::Coordinador;
    }
}
