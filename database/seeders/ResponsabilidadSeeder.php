<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Responsabilidad;
use Illuminate\Database\Seeder;

/**
 * Responsabilidades de testigos precargadas (RF-LIS-05). Idempotente.
 */
class ResponsabilidadSeeder extends Seeder
{
    public const RESPONSABILIDADES = [
        'Testigo de mesa',
        'Testigo de puesto (coordinador de puesto)',
        'Testigo ante comisión escrutadora',
        'Testigo suplente',
    ];

    public function run(): void
    {
        foreach (self::RESPONSABILIDADES as $nombre) {
            Responsabilidad::query()->firstOrCreate(['nombre' => $nombre]);
        }
    }
}
