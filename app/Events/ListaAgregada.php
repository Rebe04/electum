<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Carga en bloque de un catálogo (RF-LIS-02). Lo audita App\Listeners\AuditarListas. */
final class ListaAgregada
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $usuario,
        public readonly string $catalogo,
        public readonly int $creados,
    ) {}
}
