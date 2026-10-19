<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// RF-REF-12: el teléfono repetido se busca por igualdad entre los registros activos (aviso en vivo,
// marca del listado y su filtro). El índice de trigramas de la búsqueda no sirve para eso.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX ix_referidos_telefono_activos ON referidos (telefono, cedula) WHERE estado = 'activo'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ix_referidos_telefono_activos');
    }
};
