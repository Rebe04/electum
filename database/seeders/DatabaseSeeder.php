<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos base de toda instalación (`php artisan migrate --seed`). Para datos de
 * prueba en desarrollo: `php artisan db:seed --class=DemoSeeder`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MunicipioSeeder::class,
            ResponsabilidadSeeder::class,
        ]);
    }
}
