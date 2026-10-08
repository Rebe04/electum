<?php

declare(strict_types=1);

namespace App\Enums;

// doc 04 §3 — legado: usuarios.js:12 (PREFIJO) y alcance.js:40 (esSupervisor).
enum Rol: string
{
    case Admin = 'admin';
    case Coordinador = 'coordinador';
    case Lider = 'lider';
    case Testigo = 'testigo';

    public function prefijo(): string
    {
        return match ($this) {
            self::Lider => 'L',
            self::Coordinador => 'C',
            self::Admin => 'A',
            self::Testigo => 'T',
        };
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Coordinador => 'Coordinador',
            self::Lider => 'Líder',
            self::Testigo => 'Testigo',
        };
    }

    public function esSupervisor(): bool
    {
        return $this === self::Admin || $this === self::Coordinador;
    }
}
