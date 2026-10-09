<?php

declare(strict_types=1);

use App\Enums\EstadoReferido;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.5.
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
            $table->foreignId('puesto_id')->nullable()->index('ix_referidos_puesto')->constrained('puestos');
            $table->string('puesto_texto', 120)->nullable();
            $table->string('mesa', 10)->nullable();
            $table->foreignId('barrio_id')->index('ix_referidos_barrio')->constrained('barrios');
            $table->foreignId('lider_id')->constrained('usuarios');
            $table->foreignId('registrado_por')->constrained('usuarios');
            $table->boolean('autorizacion_datos')->default(false);
            $table->enum('estado', array_column(EstadoReferido::cases(), 'value'))->default(EstadoReferido::Activo->value);
            $table->string('motivo_descarte', 200)->nullable();
            $table->timestampTz('creado_en')->useCurrent()->index('ix_referidos_creado');
            $table->timestampTz('actualizado_en')->nullable();
            $table->foreignId('actualizado_por')->nullable()->constrained('usuarios');

            $table->foreign('municipio_id')->references('id')->on('municipios');
            $table->index(['cedula', 'estado'], 'ix_referidos_cedula');
            $table->index(['lider_id', 'estado'], 'ix_referidos_lider');
        });

        DB::statement('ALTER TABLE referidos ADD CONSTRAINT referidos_puesto_check CHECK (puesto_id IS NOT NULL OR puesto_texto IS NOT NULL)');
        // Un mismo líder no puede tener dos registros activos con la misma cédula (RF-REF-03).
        DB::statement("CREATE UNIQUE INDEX ux_referidos_lider_cedula ON referidos (lider_id, cedula) WHERE estado = 'activo'");
    }

    public function down(): void
    {
        Schema::dropIfExists('referidos');
    }
};
