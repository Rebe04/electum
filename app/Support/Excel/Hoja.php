<?php

declare(strict_types=1);

namespace App\Support\Excel;

/**
 * Hoja de un libro de Excel (RF-INF-05). Las filas pueden venir de un generador o de un cursor:
 * se leen una sola vez, al escribir.
 */
final readonly class Hoja
{
    /**
     * @param  list<Columna>  $columnas
     * @param  iterable<array<int, string|int|float|null>>  $filas  valores en el orden de las columnas
     */
    public function __construct(
        public string $nombre,
        public array $columnas,
        public iterable $filas,
        public ?string $titulo = null,
    ) {}
}
