<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.6 — legado: db.js:72. Solo inserción.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria', function (Blueprint $table) {
            $table->id();
            $table->timestampTz('fecha')->useCurrent()->index();
            $table->foreignId('usuario_id')->nullable()->index()->constrained('usuarios')->nullOnDelete();
            $table->string('accion', 40)->index();
            $table->string('detalle', 2000)->nullable();
            $table->string('ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
    }
};
