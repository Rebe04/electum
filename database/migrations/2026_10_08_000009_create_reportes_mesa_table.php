<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.9 — legado: db.js:249. Fechas con milisegundos para elegir el reporte "principal".
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reportes_mesa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('testigo_id')->constrained('testigos');
            $table->foreignId('puesto_id')->constrained('listas');
            $table->smallInteger('mesa');
            $table->integer('sufragantes')->nullable();
            $table->integer('votos_urna');
            $table->integer('blanco')->default(0);
            $table->integer('nulos')->default(0);
            $table->integer('no_marcados')->default(0);
            $table->string('observaciones', 500)->nullable();
            $table->string('foto', 80);
            $table->string('cliente_id', 64)->nullable();
            $table->foreignId('enviado_por')->constrained('usuarios');
            $table->timestampTz('creado_en', 3)->useCurrent();
            $table->timestampTz('actualizado_en', 3)->nullable();

            $table->unique(['testigo_id', 'puesto_id', 'mesa']);
            $table->index(['puesto_id', 'mesa'], 'ix_reportes_mesa');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reportes_mesa');
    }
};
