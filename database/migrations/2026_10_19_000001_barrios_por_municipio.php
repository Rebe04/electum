<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// RF-REF-02, RF-LIS-01 (2026-10-19): cada barrio pertenece a un municipio, como los puestos. Si el
// municipio de votación no tiene barrios en la lista, el barrio se escribe a mano (barrio_texto).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barrios', function (Blueprint $table) {
            $table->integer('municipio_id')->nullable();
            $table->foreign('municipio_id')->references('id')->on('municipios');
            $table->index('municipio_id', 'ix_barrios_municipio');
        });

        // Los barrios que ya había eran de la campaña entera: quedan en el municipio predeterminado
        // (RN-13). La migración lee la configuración y la tabla directamente, sin clases de la app,
        // para que un cambio futuro en el código no la rompa en una instalación nueva.
        if (DB::table('barrios')->exists()) {
            $valor = (string) config('campana.municipio_predeterminado');
            $partes = array_map('trim', explode('/', $valor));
            $municipioId = isset($partes[1])
                ? DB::table('municipios')->where('departamento', $partes[0])->where('nombre', $partes[1])->value('id')
                : null;

            if ($municipioId === null) {
                throw new RuntimeException(sprintf(
                    'MUNICIPIO_PREDETERMINADO "%s" no existe. Use el formato "Departamento/Municipio", por ejemplo "Meta/San Martín".',
                    $valor,
                ));
            }

            DB::table('barrios')->update(['municipio_id' => $municipioId]);
        }

        Schema::table('barrios', function (Blueprint $table) {
            $table->integer('municipio_id')->nullable(false)->change();
        });

        DB::statement('DROP INDEX ux_barrios');
        DB::statement('CREATE UNIQUE INDEX ux_barrios ON barrios (municipio_id, lower(nombre))');

        Schema::table('referidos', function (Blueprint $table) {
            $table->foreignId('barrio_id')->nullable()->change();
            $table->string('barrio_texto', 100)->nullable()->after('barrio_id');
        });
        DB::statement('ALTER TABLE referidos ADD CONSTRAINT referidos_barrio_check CHECK (barrio_id IS NOT NULL OR barrio_texto IS NOT NULL)');

        Schema::table('usuarios', function (Blueprint $table) {
            $table->string('barrio_texto', 100)->nullable()->after('barrio_id');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn('barrio_texto');
        });

        DB::statement('ALTER TABLE referidos DROP CONSTRAINT referidos_barrio_check');
        Schema::table('referidos', function (Blueprint $table) {
            $table->dropColumn('barrio_texto');
            $table->foreignId('barrio_id')->nullable(false)->change();
        });

        DB::statement('DROP INDEX ux_barrios');
        DB::statement('CREATE UNIQUE INDEX ux_barrios ON barrios (lower(nombre))');

        Schema::table('barrios', function (Blueprint $table) {
            $table->dropIndex('ix_barrios_municipio');
            $table->dropForeign(['municipio_id']);
            $table->dropColumn('municipio_id');
        });
    }
};
