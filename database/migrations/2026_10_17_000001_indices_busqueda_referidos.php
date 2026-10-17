<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// doc 04 §2.5: la búsqueda "contiene" del listado (RF-REF-05) usa índices de trigramas.
// pg_trgm es una extensión confiable: la crea el dueño de la base sin ser superusuario.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE INDEX ix_referidos_nombre_trgm ON referidos USING gin (nombre_completo gin_trgm_ops)');
        DB::statement('CREATE INDEX ix_referidos_cedula_trgm ON referidos USING gin (cedula gin_trgm_ops)');
        DB::statement('CREATE INDEX ix_referidos_telefono_trgm ON referidos USING gin (telefono gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ix_referidos_telefono_trgm');
        DB::statement('DROP INDEX IF EXISTS ix_referidos_cedula_trgm');
        DB::statement('DROP INDEX IF EXISTS ix_referidos_nombre_trgm');
    }
};
