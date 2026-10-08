<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.4 — legado: db.js:132 (listas_v2).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listas', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 15);
            $table->string('nombre', 100);
            $table->integer('municipio_id')->nullable();
            $table->smallInteger('mesas')->nullable();
            $table->boolean('activo')->default(true);

            $table->foreign('municipio_id')->references('id')->on('municipios');
        });

        DB::statement("ALTER TABLE listas ADD CONSTRAINT listas_tipo_check CHECK (tipo IN ('puesto', 'barrio', 'responsabilidad'))");
        DB::statement('ALTER TABLE listas ADD CONSTRAINT listas_mesas_check CHECK (mesas BETWEEN 1 AND 500)');
        DB::statement('CREATE UNIQUE INDEX ux_listas ON listas (tipo, COALESCE(municipio_id, 0), nombre)');
    }

    public function down(): void
    {
        Schema::dropIfExists('listas');
    }
};
