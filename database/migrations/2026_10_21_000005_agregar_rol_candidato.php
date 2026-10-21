<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// doc 04 §2.2 / RN-23 — el rol candidato, de solo consulta. Valores literales.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE usuarios DROP CONSTRAINT usuarios_rol_check');
        DB::statement("ALTER TABLE usuarios ADD CONSTRAINT usuarios_rol_check CHECK (rol IN ('admin', 'coordinador', 'lider', 'testigo', 'encuestador', 'almacenista', 'coordinador_agenda', 'candidato'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE usuarios DROP CONSTRAINT usuarios_rol_check');
        DB::statement("ALTER TABLE usuarios ADD CONSTRAINT usuarios_rol_check CHECK (rol IN ('admin', 'coordinador', 'lider', 'testigo', 'encuestador', 'almacenista', 'coordinador_agenda'))");
    }
};
