<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.2 / RN-20 — usuario de soporte: a lo sumo uno, y siempre un administrador activo.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->boolean('soporte')->default(false)->after('cambiar_clave');
        });

        DB::statement('CREATE UNIQUE INDEX ux_usuarios_soporte ON usuarios (soporte) WHERE soporte');
        DB::statement("ALTER TABLE usuarios ADD CONSTRAINT usuarios_soporte_admin CHECK (NOT soporte OR (rol = 'admin' AND activo))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE usuarios DROP CONSTRAINT usuarios_soporte_admin');
        DB::statement('DROP INDEX ux_usuarios_soporte');

        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn('soporte');
        });
    }
};
