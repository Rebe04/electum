<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.7 — legado: db.js:177 (+ usuario_id de la v3, db.js:239).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('testigos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_completo', 120);
            $table->string('cedula', 11)->unique();
            $table->string('telefono', 10);
            $table->string('correo', 120)->nullable();
            $table->foreignId('puesto_id')->index()->constrained('listas');
            $table->string('mesas', 400)->nullable();
            $table->foreignId('responsabilidad_id')->constrained('listas');
            $table->string('observaciones', 300)->nullable();
            $table->foreignId('registrado_por')->index()->constrained('usuarios');
            $table->boolean('activo')->default(true);
            $table->foreignId('usuario_id')->nullable()->unique()->constrained('usuarios');
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->nullable();
            $table->foreignId('actualizado_por')->nullable()->constrained('usuarios');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('testigos');
    }
};
