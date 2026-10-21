<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.2 / RF-AGE-01, RF-CTA-02 — el rol coordinador de agenda y el correo para los
// recordatorios. Valores literales.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE usuarios DROP CONSTRAINT usuarios_rol_check');
        DB::statement("ALTER TABLE usuarios ADD CONSTRAINT usuarios_rol_check CHECK (rol IN ('admin', 'coordinador', 'lider', 'testigo', 'encuestador', 'almacenista', 'coordinador_agenda'))");

        Schema::table('usuarios', function (Blueprint $table) {
            $table->string('correo', 120)->nullable()->after('telefono');
            $table->boolean('recibir_recordatorios')->default(true)->after('correo');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn(['correo', 'recibir_recordatorios']);
        });

        DB::statement('ALTER TABLE usuarios DROP CONSTRAINT usuarios_rol_check');
        DB::statement("ALTER TABLE usuarios ADD CONSTRAINT usuarios_rol_check CHECK (rol IN ('admin', 'coordinador', 'lider', 'testigo', 'encuestador', 'almacenista'))");
    }
};
