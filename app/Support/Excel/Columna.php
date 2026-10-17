<?php

declare(strict_types=1);

namespace App\Support\Excel;

/** Columna de una hoja de Excel (RF-INF-05): título, ancho y si sus valores son números. */
final readonly class Columna
{
    public function __construct(
        public string $titulo,
        public float $ancho = 15,
        public bool $numero = false,
    ) {}
}
