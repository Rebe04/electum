<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Descarga de Excel terminada (RF-INF-04). La audita App\Listeners\AuditarExportaciones. */
final class ExportacionGenerada
{
    use Dispatchable;

    /** @param  string  $detalle  "{tipo}: {n} filas; filtros: {lista}" o "…; sin filtros" */
    public function __construct(
        public readonly Usuario $usuario,
        public readonly string $detalle,
    ) {}
}
