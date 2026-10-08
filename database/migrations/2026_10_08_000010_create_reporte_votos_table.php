<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.10 — legado: db.js:268.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporte_votos', function (Blueprint $table) {
            $table->foreignId('reporte_id')->constrained('reportes_mesa')->cascadeOnDelete();
            $table->foreignId('candidato_id')->constrained('candidatos');
            $table->integer('votos');

            $table->primary(['reporte_id', 'candidato_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporte_votos');
    }
};
