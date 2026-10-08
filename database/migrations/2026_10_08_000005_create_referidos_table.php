<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.5 — legado: db.js:146 (referidos_v2).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referidos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_completo', 120);
            $table->string('cedula', 11);
            $table->string('telefono', 10);
            $table->integer('municipio_id')->index('ix_referidos_municipio');
            $table->foreignId('puesto_id')->nullable()->index('ix_referidos_puesto')->constrained('listas');
            $table->string('puesto_texto', 120)->nullable();
            $table->string('mesa', 10)->nullable();
            $table->foreignId('barrio_id')->index('ix_referidos_barrio')->constrained('listas');
            $table->foreignId('lider_id')->constrained('usuarios');
            $table->foreignId('registrado_por')->constrained('usuarios');
            $table->boolean('autorizacion_datos')->default(false);
            $table->string('estado', 12)->default('activo');
            $table->string('motivo_descarte', 200)->nullable();
            $table->timestampTz('creado_en')->useCurrent()->index('ix_referidos_creado');
            $table->timestampTz('actualizado_en')->nullable();
            $table->foreignId('actualizado_por')->nullable()->constrained('usuarios');

            $table->foreign('municipio_id')->references('id')->on('municipios');
            $table->index(['cedula', 'estado'], 'ix_referidos_cedula');
            $table->index(['lider_id', 'estado'], 'ix_referidos_lider');
        });

        DB::statement("ALTER TABLE referidos ADD CONSTRAINT referidos_estado_check CHECK (estado IN ('activo', 'descartado'))");
        DB::statement('ALTER TABLE referidos ADD CONSTRAINT referidos_puesto_check CHECK (puesto_id IS NOT NULL OR puesto_texto IS NOT NULL)');
        // Un mismo líder no puede tener dos registros activos con la misma cédula (db.js:172).
        DB::statement("CREATE UNIQUE INDEX ux_referidos_lider_cedula ON referidos (lider_id, cedula) WHERE estado = 'activo'");
    }

    public function down(): void
    {
        Schema::dropIfExists('referidos');
    }
};
