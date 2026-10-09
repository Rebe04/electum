<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.4 — catálogos de RF-LIS. Los nombres son únicos sin distinguir mayúsculas.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('puestos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);
            $table->integer('municipio_id')->nullable();
            $table->smallInteger('mesas')->nullable();
            $table->boolean('activo')->default(true);

            $table->foreign('municipio_id')->references('id')->on('municipios');
        });

        Schema::create('barrios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);
            $table->boolean('activo')->default(true);
        });

        Schema::create('responsabilidades', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100);
            $table->boolean('activo')->default(true);
        });

        // Blueprint no soporta índices únicos por expresión.
        DB::statement('ALTER TABLE puestos ADD CONSTRAINT puestos_mesas_check CHECK (mesas BETWEEN 1 AND 500)');
        DB::statement('CREATE UNIQUE INDEX ux_puestos ON puestos (municipio_id, lower(nombre)) NULLS NOT DISTINCT');
        DB::statement('CREATE UNIQUE INDEX ux_barrios ON barrios (lower(nombre))');
        DB::statement('CREATE UNIQUE INDEX ux_responsabilidades ON responsabilidades (lower(nombre))');
    }

    public function down(): void
    {
        Schema::dropIfExists('responsabilidades');
        Schema::dropIfExists('barrios');
        Schema::dropIfExists('puestos');
    }
};
