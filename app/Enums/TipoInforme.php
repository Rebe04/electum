<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\Usuario;

/**
 * Informes tabulares (RF-INF-03), en el orden de las pestañas y de las hojas de la exportación
 * completa (RF-INF-04). `base` solo se exporta.
 */
enum TipoInforme: string
{
    case Base = 'base';
    case Municipios = 'municipios';
    case Barrios = 'barrios';
    case Puestos = 'puestos';
    case Mesas = 'mesas';
    case Lideres = 'lideres';
    case Coordinadores = 'coordinadores';
    case Duplicados = 'duplicados';
    case SinMesa = 'sin_mesa';

    public function titulo(): string
    {
        return __("informes.titulos.{$this->value}");
    }

    /** Nombre de la pestaña y de la hoja de Excel. */
    public function etiqueta(): string
    {
        return __("informes.etiquetas.{$this->value}");
    }

    public function permitidoPara(Usuario $quien): bool
    {
        return match ($this) {
            self::Lideres, self::Duplicados, self::Base => $quien->rol->esSupervisor(),
            self::Coordinadores => $quien->rol === Rol::Admin,
            default => true,
        };
    }

    /** Lleva fila Total en la pantalla (RF-INF-03). */
    public function conTotal(): bool
    {
        return in_array($this, [self::Municipios, self::Barrios, self::Puestos, self::Coordinadores, self::Lideres], true);
    }

    public function enPantalla(): bool
    {
        return $this !== self::Base;
    }

    /**
     * Informes de la pantalla que el rol puede ver, en orden.
     *
     * @return list<self>
     */
    public static function enPantallaPara(Usuario $quien): array
    {
        return array_values(array_filter(self::cases(), fn (self $tipo): bool => $tipo->enPantalla() && $tipo->permitidoPara($quien)));
    }

    /**
     * Hojas de la exportación completa para el rol, en orden.
     *
     * @return list<self>
     */
    public static function exportablesPara(Usuario $quien): array
    {
        return array_values(array_filter(self::cases(), fn (self $tipo): bool => $tipo->permitidoPara($quien)));
    }
}
