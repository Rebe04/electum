<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.2 — legado: db.js:208 (usuarios_v3). COLLATE NOCASE ⇒ índices únicos lower().
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuarios', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20);
            $table->string('nombre', 100);
            $table->string('usuario', 60);
            $table->string('telefono', 10)->nullable();
            $table->string('password');
            $table->string('rol', 12);
            $table->foreignId('coordinador_id')->nullable()->index()->constrained('usuarios')->nullOnDelete();
            $table->boolean('activo')->default(true);
            $table->boolean('cambiar_clave')->default(true);
            $table->smallInteger('intentos_fallidos')->default(0);
            $table->timestampTz('bloqueado_hasta')->nullable();
            $table->timestampTz('ultimo_acceso')->nullable();
            // Ficha (líderes y coordinadores)
            $table->string('cedula', 11)->nullable()->unique();
            $table->integer('municipio_id')->nullable();
            $table->foreignId('puesto_id')->nullable()->constrained('listas');
            $table->string('puesto_texto', 120)->nullable();
            $table->string('mesa', 10)->nullable();
            $table->foreignId('barrio_id')->nullable()->constrained('listas');
            $table->string('foto', 80)->nullable();
            $table->boolean('autorizacion_datos')->default(false);
            $table->timestampTz('ficha_actualizada')->nullable();
            $table->timestampTz('creado_en')->useCurrent();

            $table->foreign('municipio_id')->references('id')->on('municipios');
        });

        DB::statement("ALTER TABLE usuarios ADD CONSTRAINT usuarios_rol_check CHECK (rol IN ('admin', 'coordinador', 'lider', 'testigo'))");
        DB::statement('CREATE UNIQUE INDEX ux_usuarios_codigo ON usuarios (lower(codigo))');
        DB::statement('CREATE UNIQUE INDEX ux_usuarios_usuario ON usuarios (lower(usuario))');
    }

    public function down(): void
    {
        Schema::dropIfExists('usuarios');
    }
};
