<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.15–2.17 — almacén (RF-ALM): insumos, movimientos y sus líneas. Valores literales.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insumos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60);
            $table->string('unidad', 20)->default('unidades');
            $table->integer('existencia')->default(0);
            $table->integer('minimo_alerta')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestampTz('creado_en')->useCurrent();
        });

        DB::statement('CREATE UNIQUE INDEX ux_insumos_nombre ON insumos (lower(nombre))');
        DB::statement('ALTER TABLE insumos ADD CONSTRAINT insumos_existencia_check CHECK (existencia >= 0)');
        DB::statement('ALTER TABLE insumos ADD CONSTRAINT insumos_minimo_check CHECK (minimo_alerta BETWEEN 0 AND 100000)');

        Schema::create('movimientos_almacen', function (Blueprint $table) {
            $table->id();
            $table->enum('tipo', ['entrada', 'entrega', 'devolucion']);
            $table->date('fecha');
            $table->string('acta', 40)->nullable();
            $table->string('nota', 300)->nullable();
            $table->enum('persona_tipo', ['usuario', 'referido', 'externa'])->nullable();
            $table->foreignId('usuario_id')->nullable()->index('ix_movimientos_usuario')->constrained('usuarios')->nullOnDelete();
            $table->foreignId('referido_id')->nullable()->constrained('referidos')->nullOnDelete();
            $table->string('cedula', 11)->nullable()->index('ix_movimientos_cedula');
            $table->string('nombre', 120)->nullable();
            $table->string('telefono', 10)->nullable();
            $table->integer('municipio_id')->nullable();
            $table->foreignId('barrio_id')->nullable()->constrained('barrios');
            $table->string('barrio_texto', 100)->nullable();
            $table->foreignId('registrado_por')->constrained('usuarios');
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('confirmado_en')->nullable();
            $table->timestampTz('anulado_en')->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('usuarios');
            $table->string('motivo_anulacion', 200)->nullable();

            $table->foreign('municipio_id')->references('id')->on('municipios');
            $table->index(['fecha', 'id'], 'ix_movimientos_fecha');
        });

        // Las entradas no tienen persona; entregas y devoluciones, siempre con cédula y nombre.
        DB::statement("ALTER TABLE movimientos_almacen ADD CONSTRAINT movimientos_persona_check CHECK ((tipo = 'entrada') = (persona_tipo IS NULL) AND (persona_tipo IS NULL OR (cedula IS NOT NULL AND nombre IS NOT NULL)))");
        DB::statement('ALTER TABLE movimientos_almacen ADD CONSTRAINT movimientos_anulacion_check CHECK ((anulado_en IS NULL) = (motivo_anulacion IS NULL))');

        Schema::create('movimiento_lineas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('movimiento_id')->constrained('movimientos_almacen');
            $table->foreignId('insumo_id')->index('ix_lineas_insumo')->constrained('insumos');
            $table->integer('cantidad');

            $table->unique(['movimiento_id', 'insumo_id'], 'ux_lineas_movimiento_insumo');
        });

        DB::statement('ALTER TABLE movimiento_lineas ADD CONSTRAINT lineas_cantidad_check CHECK (cantidad BETWEEN 1 AND 100000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('movimiento_lineas');
        Schema::dropIfExists('movimientos_almacen');
        Schema::dropIfExists('insumos');
    }
};
