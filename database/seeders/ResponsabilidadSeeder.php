<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TipoLista;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Responsabilidades de testigos precargadas (RF-LIS-05, db.js:110). Idempotente.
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
        DB::table('listas')->insertOrIgnore(array_map(
            fn (string $nombre) => ['tipo' => TipoLista::Responsabilidad->value, 'nombre' => $nombre],
            self::RESPONSABILIDADES,
        ));
    }
}
