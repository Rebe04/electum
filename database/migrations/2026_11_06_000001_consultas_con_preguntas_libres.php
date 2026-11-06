<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2.12–2.14d (RF-CON-01, RF-CON-13, decisión del 2026-11-06): las preguntas y opciones las define
// el administrador. Cada consulta anterior pasa a tener sus 5 preguntas como filas (con `clave`, para
// reconocer las respuestas de los celulares con la versión anterior) y cada respuesta conserva lo que
// respondió. Valores literales: la migración no depende de los enums ni de los textos de la aplicación.
return new class extends Migration
{
    private const array DECISIONES = ['Totalmente decidido', 'Puede cambiar', 'No ha decidido'];

    private const array EDADES = ['18–29', '30–44', '45–59', '60 o más'];

    private const array CLAVES = ['intencion', 'segunda', 'decision', 'problema', 'edad'];

    public function up(): void
    {
        Schema::create('consulta_preguntas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consulta_id')->constrained('consultas')->cascadeOnDelete();
            $table->integer('orden');
            $table->string('texto', 200);
            $table->boolean('principal')->default(false);
            $table->string('clave', 10)->nullable();

            $table->index(['consulta_id', 'orden']);
        });

        Schema::create('consulta_opciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pregunta_id')->constrained('consulta_preguntas')->cascadeOnDelete();
            $table->integer('orden');
            $table->string('texto', 120);
            $table->boolean('de_la_campana')->default(false);

            $table->index(['pregunta_id', 'orden']);
        });

        Schema::create('consulta_respuesta_valores', function (Blueprint $table) {
            $table->foreignId('respuesta_id')->constrained('consulta_respuestas')->cascadeOnDelete();
            $table->foreignId('pregunta_id')->constrained('consulta_preguntas');
            $table->foreignId('opcion_id')->constrained('consulta_opciones');

            $table->primary(['respuesta_id', 'pregunta_id']);
            $table->index('opcion_id');
            $table->index('pregunta_id');
        });

        // Lo que el servidor no puede contar (RF-CON-13): anónimo, como las respuestas (RN-19).
        Schema::create('consulta_revisiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consulta_id')->constrained('consultas');
            $table->foreignId('encuestador_id')->constrained('usuarios');
            $table->foreignId('barrio_id')->nullable()->constrained('barrios');
            $table->jsonb('respuestas');
            $table->string('motivo', 300);
            $table->string('cliente_id', 64)->unique();
            $table->timestampTz('capturada_en');
            $table->timestampTz('recibida_en');
            $table->string('estado', 12)->default('por_revisar');
            $table->string('motivo_descarte', 200)->nullable();
            $table->foreignId('revisada_por')->nullable()->constrained('usuarios');
            $table->timestampTz('revisada_en')->nullable();
            $table->foreignId('respuesta_id')->nullable()->constrained('consulta_respuestas');

            $table->index(['consulta_id', 'estado']);
            $table->index('encuestador_id');
            $table->index('barrio_id');
        });

        DB::statement('CREATE UNIQUE INDEX consulta_preguntas_principal_unica ON consulta_preguntas (consulta_id) WHERE principal');
        DB::statement('CREATE UNIQUE INDEX consulta_opciones_campana_unica ON consulta_opciones (pregunta_id) WHERE de_la_campana');
        DB::statement("ALTER TABLE consulta_revisiones ADD CONSTRAINT consulta_revisiones_estado_check CHECK (estado IN ('por_revisar', 'aceptada', 'descartada'))");

        Schema::table('consultas', function (Blueprint $table) {
            $table->timestampTz('eliminada_en')->nullable();
        });
        Schema::table('consulta_respuestas', function (Blueprint $table) {
            $table->string('firma', 32)->nullable();
        });

        DB::table('consultas')->orderBy('id')->each(function (stdClass $consulta): void {
            $this->crearPreguntas($consulta);
        });

        foreach (self::CLAVES as $clave) {
            DB::insert(
                "INSERT INTO consulta_respuesta_valores (respuesta_id, pregunta_id, opcion_id)
                 SELECT r.id, p.id, o.id FROM consulta_respuestas r
                 JOIN consulta_preguntas p ON p.consulta_id = r.consulta_id AND p.clave = ?
                 JOIN consulta_opciones o ON o.pregunta_id = p.id AND o.texto = r.{$clave}",
                [$clave],
            );
        }

        // Ninguna respuesta se puede quedar sin alguno de sus valores.
        $esperados = DB::table('consulta_respuestas')->count() * count(self::CLAVES);

        if (DB::table('consulta_respuesta_valores')->count() !== $esperados) {
            throw new RuntimeException('La conversión de las respuestas de consultas no cuadra: no se cambió nada.');
        }

        // Las mismas respuestas dan la misma firma que al guardar una nueva (PreguntasConsulta::firma).
        DB::statement(
            "UPDATE consulta_respuestas r SET firma = md5(s.valores) FROM (
                SELECT respuesta_id, string_agg(opcion_id::text, '|' ORDER BY pregunta_id) AS valores
                FROM consulta_respuesta_valores GROUP BY respuesta_id
            ) s WHERE s.respuesta_id = r.id",
        );
        DB::statement('ALTER TABLE consulta_respuestas ALTER COLUMN firma SET NOT NULL');

        Schema::table('consulta_respuestas', function (Blueprint $table) {
            $table->dropColumn(self::CLAVES);
        });
        Schema::table('consultas', function (Blueprint $table) {
            $table->dropColumn(['candidatos', 'problemas', 'candidato_propio']);
        });
    }

    /**
     * Vuelve a las 5 preguntas fijas si todo cabe en ellas; si no, se detiene sin cambiar nada
     * para no perder respuestas (se restaura el respaldo).
     */
    public function down(): void
    {
        $sinClave = DB::table('consultas')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('consulta_preguntas')
                ->whereColumn('consulta_preguntas.consulta_id', 'consultas.id')->where('clave', 'intencion'))
            ->exists();

        if ($sinClave || DB::table('consulta_revisiones')->exists() || DB::table('consultas')->whereNotNull('eliminada_en')->exists()) {
            throw new RuntimeException('Hay consultas que no caben en las 5 preguntas fijas: restaure el respaldo en lugar de revertir.');
        }

        Schema::table('consultas', function (Blueprint $table) {
            $table->jsonb('candidatos')->nullable();
            $table->jsonb('problemas')->nullable();
            $table->string('candidato_propio', 60)->nullable();
        });
        Schema::table('consulta_respuestas', function (Blueprint $table) {
            $table->string('intencion', 60)->nullable();
            $table->string('segunda', 60)->nullable();
            $table->string('decision', 20)->nullable();
            $table->string('problema', 60)->nullable();
            $table->string('edad', 10)->nullable();
        });

        $opciones = fn (string $clave): string => "(SELECT coalesce(jsonb_agg(o.texto ORDER BY o.orden), '[]'::jsonb) FROM consulta_opciones o
            JOIN consulta_preguntas p ON p.id = o.pregunta_id WHERE p.consulta_id = consultas.id AND p.clave = '{$clave}')";
        DB::statement('UPDATE consultas SET candidatos = '.$opciones('intencion').', problemas = '.$opciones('problema').',
            candidato_propio = (SELECT o.texto FROM consulta_opciones o JOIN consulta_preguntas p ON p.id = o.pregunta_id
                WHERE p.consulta_id = consultas.id AND o.de_la_campana LIMIT 1)');

        foreach (self::CLAVES as $clave) {
            DB::statement(
                "UPDATE consulta_respuestas r SET {$clave} = o.texto FROM consulta_respuesta_valores v
                 JOIN consulta_preguntas p ON p.id = v.pregunta_id AND p.clave = ?
                 JOIN consulta_opciones o ON o.id = v.opcion_id WHERE v.respuesta_id = r.id",
                [$clave],
            );
            DB::statement("ALTER TABLE consulta_respuestas ALTER COLUMN {$clave} SET NOT NULL");
        }

        DB::statement('ALTER TABLE consultas ALTER COLUMN candidatos SET NOT NULL');
        DB::statement('ALTER TABLE consultas ALTER COLUMN problemas SET NOT NULL');
        DB::statement("ALTER TABLE consulta_respuestas ADD CONSTRAINT consulta_respuestas_decision_check CHECK (decision IN ('Totalmente decidido', 'Puede cambiar', 'No ha decidido'))");
        DB::statement("ALTER TABLE consulta_respuestas ADD CONSTRAINT consulta_respuestas_edad_check CHECK (edad IN ('18–29', '30–44', '45–59', '60 o más'))");

        Schema::table('consulta_respuestas', function (Blueprint $table) {
            $table->dropColumn('firma');
        });
        Schema::table('consultas', function (Blueprint $table) {
            $table->dropColumn('eliminada_en');
        });
        Schema::dropIfExists('consulta_revisiones');
        Schema::dropIfExists('consulta_respuesta_valores');
        Schema::dropIfExists('consulta_opciones');
        Schema::dropIfExists('consulta_preguntas');
    }

    /** Las 5 preguntas de una consulta anterior, con toda opción que ya tenga respuestas aunque no esté en su lista. */
    private function crearPreguntas(stdClass $consulta): void
    {
        /** @var list<string> $candidatos */
        $candidatos = json_decode((string) $consulta->candidatos, true);
        /** @var list<string> $problemas */
        $problemas = json_decode((string) $consulta->problemas, true);
        $noSabe = fn (string $opcion): bool => preg_replace('/\s*\/\s*/', '/', mb_strtolower(trim($opcion))) === 'no sabe/no responde';
        $preguntas = [
            ['intencion', 'Si las elecciones fueran hoy, ¿por quién votaría?', $candidatos],
            ['segunda', '¿Y su segunda opción?', [...array_values(array_filter($candidatos, fn (string $c): bool => ! $noSabe($c))), 'Ninguna']],
            ['decision', '¿Qué tan decidido está?', self::DECISIONES],
            ['problema', '¿Cuál es el problema más importante del municipio?', $problemas],
            ['edad', 'Rango de edad', self::EDADES],
        ];

        foreach ($preguntas as $orden => [$clave, $texto, $opciones]) {
            $pregunta = DB::table('consulta_preguntas')->insertGetId([
                'consulta_id' => $consulta->id, 'orden' => $orden, 'texto' => $texto, 'principal' => $clave === 'intencion', 'clave' => $clave,
            ]);
            $usadas = DB::table('consulta_respuestas')->where('consulta_id', $consulta->id)->distinct()->orderBy($clave)->pluck($clave)->all();

            foreach (array_values(array_unique([...$opciones, ...$usadas])) as $i => $opcion) {
                DB::table('consulta_opciones')->insert([
                    'pregunta_id' => $pregunta, 'orden' => $i, 'texto' => $opcion,
                    'de_la_campana' => $clave === 'intencion' && $opcion === $consulta->candidato_propio,
                ]);
            }
        }
    }
};
