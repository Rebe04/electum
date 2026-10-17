<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Sin mesa" es siempre `mesa IS NULL` (RF-INF-03, RF-REF-05): un texto vacío o de solo espacios
 * no se puede guardar. Si alguno quedó, pasa a NULL antes de la restricción.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("UPDATE referidos SET mesa = NULL WHERE btrim(mesa) = ''");
        DB::statement("ALTER TABLE referidos ADD CONSTRAINT referidos_mesa_no_vacia CHECK (mesa IS NULL OR btrim(mesa) <> '')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE referidos DROP CONSTRAINT IF EXISTS referidos_mesa_no_vacia');
    }
};
