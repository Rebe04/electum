<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.12–2.14 (RF-CON). Valores literales en los checks: la migración no depende de los enums.
// Las respuestas son anónimas por diseño (RN-19): no hay columna para datos de quien responde.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->jsonb('candidatos');
            $table->jsonb('problemas');
            $table->string('candidato_propio', 60)->nullable();
            $table->string('estado', 10)->default('abierta');
            $table->foreignId('creada_por')->constrained('usuarios');
            $table->timestampTz('creada_en')->useCurrent();
            $table->timestampTz('cerrada_en')->nullable();
        });

        // Borrar una consulta (solo sin respuestas, RF-CON-04) borra sus asignaciones.
        Schema::create('consulta_asignaciones', function (Blueprint $table) {
            $table->foreignId('consulta_id')->constrained('consultas')->cascadeOnDelete();
            $table->foreignId('encuestador_id')->constrained('usuarios');
            $table->foreignId('barrio_id')->constrained('barrios');
            $table->integer('meta')->default(0);

            $table->primary(['consulta_id', 'encuestador_id', 'barrio_id']);
            $table->index('encuestador_id');
            $table->index('barrio_id');
        });

        Schema::create('consulta_respuestas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consulta_id')->constrained('consultas');
            $table->foreignId('encuestador_id')->constrained('usuarios');
            $table->foreignId('barrio_id')->constrained('barrios');
            $table->string('intencion', 60);
            $table->string('segunda', 60);
            $table->string('decision', 20);
            $table->string('problema', 60);
            $table->string('edad', 10);
            $table->string('cliente_id', 64)->unique();
            $table->timestampTz('capturada_en');
            $table->timestampTz('recibida_en');
            $table->boolean('anulada')->default(false);
            $table->string('motivo_anulacion', 200)->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('usuarios');

            $table->index(['consulta_id', 'anulada']);
            $table->index(['encuestador_id', 'capturada_en']);
            $table->index('barrio_id');
        });

        DB::statement("ALTER TABLE consultas ADD CONSTRAINT consultas_estado_check CHECK (estado IN ('abierta', 'cerrada'))");
        DB::statement('ALTER TABLE consulta_asignaciones ADD CONSTRAINT consulta_asignaciones_meta_check CHECK (meta BETWEEN 0 AND 5000)');
        DB::statement("ALTER TABLE consulta_respuestas ADD CONSTRAINT consulta_respuestas_decision_check CHECK (decision IN ('Totalmente decidido', 'Puede cambiar', 'No ha decidido'))");
        DB::statement("ALTER TABLE consulta_respuestas ADD CONSTRAINT consulta_respuestas_edad_check CHECK (edad IN ('18–29', '30–44', '45–59', '60 o más'))");
        DB::statement('ALTER TABLE consulta_respuestas ADD CONSTRAINT consulta_respuestas_anulada_check CHECK (NOT anulada OR motivo_anulacion IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('consulta_respuestas');
        Schema::dropIfExists('consulta_asignaciones');
        Schema::dropIfExists('consultas');
    }
};
