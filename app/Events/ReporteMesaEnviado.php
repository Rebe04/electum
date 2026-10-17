<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\ReporteMesa;
use App\Models\Usuario;
use Illuminate\Foundation\Events\Dispatchable;

/** Reporte E-14 guardado (RF-DIA-04): e14_reportado o e14_corregido. Lo audita App\Listeners\AuditarDiaE. */
final class ReporteMesaEnviado
{
    use Dispatchable;

    public function __construct(
        public readonly Usuario $por,
        public readonly ReporteMesa $reporte,
        public readonly bool $corregido,
    ) {}
}
