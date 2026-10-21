<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.18–2.19 — agenda del candidato (RF-AGE) y ajustes de la campaña. Valores literales.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agenda_eventos', function (Blueprint $table) {
            $table->id();
            $table->string('titulo', 120);
            $table->enum('tipo', ['reunion', 'recorrido', 'evento_publico', 'medios', 'institucional']);
            $table->timestampTz('inicio')->index('ix_agenda_inicio');
            $table->timestampTz('fin')->nullable();
            $table->string('lugar', 200);
            $table->string('objetivo', 500)->nullable();
            $table->string('solicitante_nombre', 120)->nullable();
            $table->string('solicitante_telefono', 10)->nullable();
            $table->string('solicitante_organizacion', 120)->nullable();
            $table->foreignId('responsable_id')->nullable()->index('ix_agenda_responsable')->constrained('usuarios')->nullOnDelete();
            $table->integer('asistentes_estimados')->nullable();
            $table->integer('asistentes_reales')->nullable();
            $table->enum('estado', ['programada', 'reprogramada', 'realizada', 'cancelada'])->default('programada');
            $table->integer('reprogramaciones')->default(0);
            $table->enum('prioridad', ['baja', 'normal', 'alta'])->default('normal');
            $table->integer('recordatorio_minutos')->default(30);
            $table->timestampTz('recordatorio_enviado_en')->nullable();
            $table->string('motivo_cancelacion', 200)->nullable();
            $table->string('nota', 500)->nullable();
            $table->foreignId('creado_por')->constrained('usuarios');
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->nullable();
        });

        DB::statement('ALTER TABLE agenda_eventos ADD CONSTRAINT agenda_fin_check CHECK (fin IS NULL OR fin > inicio)');
        DB::statement('ALTER TABLE agenda_eventos ADD CONSTRAINT agenda_asistentes_check CHECK ((asistentes_estimados IS NULL OR asistentes_estimados BETWEEN 0 AND 100000) AND (asistentes_reales IS NULL OR asistentes_reales BETWEEN 0 AND 100000))');
        DB::statement('ALTER TABLE agenda_eventos ADD CONSTRAINT agenda_recordatorio_check CHECK (recordatorio_minutos IN (0, 15, 30, 60, 120, 1440))');
        DB::statement("ALTER TABLE agenda_eventos ADD CONSTRAINT agenda_cancelacion_check CHECK ((estado = 'cancelada') = (motivo_cancelacion IS NOT NULL))");
        // Los recordatorios pendientes se buscan cada minuto (RF-AGE-07).
        DB::statement("CREATE INDEX ix_agenda_por_avisar ON agenda_eventos (inicio) WHERE recordatorio_enviado_en IS NULL AND recordatorio_minutos > 0 AND estado IN ('programada', 'reprogramada')");

        Schema::create('ajustes', function (Blueprint $table) {
            $table->string('clave', 60)->primary();
            $table->jsonb('valor');
            $table->timestampTz('actualizado_en')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustes');
        Schema::dropIfExists('agenda_eventos');
    }
};
