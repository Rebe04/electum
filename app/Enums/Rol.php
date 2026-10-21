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
    case CoordinadorAgenda = 'coordinador_agenda';
    case Candidato = 'candidato';

    public function prefijo(): string
    {
        return match ($this) {
            self::Lider => 'L',
            self::Coordinador => 'C',
            self::Admin => 'A',
            self::Testigo => 'T',
            self::Encuestador => 'E',
            self::Almacenista => 'ALM',
            self::CoordinadorAgenda => 'AG',
            self::Candidato => 'CAN',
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
            self::CoordinadorAgenda => 'Coordinador de agenda',
            self::Candidato => 'Candidato',
        };
    }

    /**
     * Roles que nunca tienen referidos a su nombre (RN-16, RN-18, RN-21, RN-22, RN-23): no salen como líderes en
     * los filtros.
     *
     * @return list<string>
     */
    public static function sinRegistros(): array
    {
        return [self::Testigo->value, self::Encuestador->value, self::Almacenista->value, self::CoordinadorAgenda->value, self::Candidato->value];
    }

    /**
     * Roles con ficha (RF-USU-03, RF-FIC-01): todo el equipo de trabajo (decisión del dueño,
     * 2026-10-21); el administrador y el candidato no, y el testigo tiene sus datos en Testigos.
     *
     * @return list<self>
     */
    public static function conFicha(): array
    {
        return [self::Lider, self::Coordinador, self::CoordinadorAgenda, self::Almacenista, self::Encuestador];
    }

    public function llevaFicha(): bool
    {
        return in_array($this, self::conFicha(), true);
    }

    /** Recibe los recordatorios de la agenda por correo y tiene campo de correo (RF-AGE-07). */
    public function recibeRecordatorios(): bool
    {
        return $this === self::CoordinadorAgenda || $this === self::Candidato;
    }

    /** Ve la campaña completa, sin alcance: el administrador y el candidato (RN-23). */
    public function veTodo(): bool
    {
        return $this === self::Admin || $this === self::Candidato;
    }

    /** Ve las pantallas de supervisión (sin poder cambiar nada si es el candidato, RN-23). */
    public function veComoSupervisor(): bool
    {
        return $this->esSupervisor() || $this === self::Candidato;
    }

    public function esSupervisor(): bool
    {
        return $this === self::Admin || $this === self::Coordinador;
    }
}
