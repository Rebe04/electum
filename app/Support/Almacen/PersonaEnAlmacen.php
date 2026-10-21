<?php

declare(strict_types=1);

namespace App\Support\Almacen;

use App\Enums\PersonaAlmacen;

/**
 * Quien recibe o devuelve insumos (RF-ALM-05): sus datos y su lugar en este momento, tal como se
 * guardan en el movimiento (RF-ALM-06).
 */
final readonly class PersonaEnAlmacen
{
    public function __construct(
        public PersonaAlmacen $tipo,
        public string $cedula,
        public string $nombre,
        public ?string $telefono = null,
        public ?int $municipioId = null,
        public ?int $barrioId = null,
        public ?string $barrioTexto = null,
        public ?int $usuarioId = null,
        public ?int $referidoId = null,
        /** Rol del usuario encontrado, para mostrarlo ("Usuario · Líder"). */
        public ?string $rol = null,
    ) {}

    /** @return array<string, mixed> columnas de `movimientos_almacen` */
    public function atributos(): array
    {
        return [
            'persona_tipo' => $this->tipo,
            'usuario_id' => $this->usuarioId,
            'referido_id' => $this->referidoId,
            'cedula' => $this->cedula,
            'nombre' => $this->nombre,
            // El teléfono solo se guarda de las personas externas (RF-ALM-11).
            'telefono' => $this->tipo === PersonaAlmacen::Externa ? $this->telefono : null,
            'municipio_id' => $this->municipioId,
            'barrio_id' => $this->barrioId,
            'barrio_texto' => $this->barrioId === null ? $this->barrioTexto : null,
        ];
    }
}
