<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// RF-CON-06, RF-CON-11, RF-CON-12: los conteos de respuestas válidas por encuestador y barrio (en
// cada envío del celular, en Mis barrios y en Trabajo de campo) leen solo las no anuladas.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX ix_consulta_respuestas_validas ON consulta_respuestas (consulta_id, encuestador_id, barrio_id) WHERE NOT anulada');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ix_consulta_respuestas_validas');
    }
};
