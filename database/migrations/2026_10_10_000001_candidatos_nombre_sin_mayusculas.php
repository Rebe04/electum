<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// doc 04 §2.8, RF-LIS-06: el nombre del candidato es único sin distinguir mayúsculas, como en los catálogos.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE candidatos DROP CONSTRAINT candidatos_nombre_unique');
        DB::statement('CREATE UNIQUE INDEX ux_candidatos ON candidatos (lower(nombre))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX ux_candidatos');
        DB::statement('ALTER TABLE candidatos ADD CONSTRAINT candidatos_nombre_unique UNIQUE (nombre)');
    }
};
