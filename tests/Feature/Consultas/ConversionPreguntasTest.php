<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaPregunta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/** Corre `up` o `down` de la migración que pasa de las 5 preguntas fijas a las de cada consulta. */
function migrarPreguntas(string $metodo): void
{
    $migracion = require database_path('migrations/2026_11_06_000001_consultas_con_preguntas_libres.php');
    $migracion->{$metodo}();
}

/**
 * @param  array<string, mixed>  $cambios
 */
function respuestaAntigua(int $consulta, int $encuestador, int $barrio, array $cambios = []): int
{
    return (int) DB::table('consulta_respuestas')->insertGetId([
        'consulta_id' => $consulta, 'encuestador_id' => $encuestador, 'barrio_id' => $barrio,
        'intencion' => 'Ana', 'segunda' => 'Beto', 'decision' => 'Puede cambiar', 'problema' => 'Empleo', 'edad' => '18–29',
        'cliente_id' => fake()->uuid(), 'capturada_en' => now(), 'recibida_en' => now(),
        ...$cambios,
    ]);
}

describe('RF-CON-01 Paso a preguntas libres: no se pierde ninguna respuesta', function () {
    it('cada consulta anterior queda con sus 5 preguntas y cada respuesta con lo que respondió', function () {
        $admin = Usuario::factory()->admin()->create();
        $encuestador = Usuario::factory()->encuestador()->create();
        $barrio = Barrio::factory()->create();
        migrarPreguntas('down');

        $id = (int) DB::table('consultas')->insertGetId([
            'nombre' => 'Sondeo anterior', 'candidatos' => json_encode(['Ana', 'Beto', 'No sabe / No responde']), 'problemas' => json_encode(['Empleo', 'Vías']),
            'candidato_propio' => 'Ana', 'creada_por' => $admin->id,
        ]);
        $normal = respuestaAntigua($id, $encuestador->id, $barrio->id);
        $igual = respuestaAntigua($id, $encuestador->id, $barrio->id);
        $distinta = respuestaAntigua($id, $encuestador->id, $barrio->id, ['edad' => '60 o más']);
        // El sistema anterior aceptaba esta segunda opción, que hoy no está en la lista: no se pierde.
        $fuera = respuestaAntigua($id, $encuestador->id, $barrio->id, ['segunda' => 'No sabe / No responde', 'anulada' => true, 'motivo_anulacion' => 'x', 'anulada_por' => $admin->id]);

        migrarPreguntas('up');

        $consulta = Consulta::query()->findOrFail($id)->load('preguntas.opciones');
        $textos = fn (int $respuesta): array => ConsultaRespuesta::query()->findOrFail($respuesta)->valores()->with(['opcion', 'pregunta'])->get()
            ->sortBy(fn ($v) => $v->pregunta->orden)->map(fn ($v) => $v->opcion->texto)->values()->all();

        expect($consulta->preguntas->pluck('clave')->all())->toBe(['intencion', 'segunda', 'decision', 'problema', 'edad'])
            ->and($consulta->preguntas->pluck('texto')->all())->toBe([
                'Si las elecciones fueran hoy, ¿por quién votaría?', '¿Y su segunda opción?', '¿Qué tan decidido está?', '¿Cuál es el problema más importante del municipio?', 'Rango de edad',
            ])
            ->and($consulta->preguntaPrincipal()?->clave)->toBe('intencion')
            ->and($consulta->opcionCampana()?->texto)->toBe('Ana')
            ->and($consulta->preguntas[0]->opciones->pluck('texto')->all())->toBe(['Ana', 'Beto', 'No sabe / No responde'])
            ->and($consulta->preguntas[1]->opciones->pluck('texto')->all())->toBe(['Ana', 'Beto', 'Ninguna', 'No sabe / No responde'])
            ->and($consulta->preguntas[2]->opciones->pluck('texto')->all())->toBe(['Totalmente decidido', 'Puede cambiar', 'No ha decidido'])
            ->and($consulta->preguntas[3]->opciones->pluck('texto')->all())->toBe(['Empleo', 'Vías'])
            ->and($consulta->preguntas[4]->opciones->pluck('texto')->all())->toBe(['18–29', '30–44', '45–59', '60 o más'])
            ->and($textos($normal))->toBe(['Ana', 'Beto', 'Puede cambiar', 'Empleo', '18–29'])
            ->and($textos($fuera))->toBe(['Ana', 'No sabe / No responde', 'Puede cambiar', 'Empleo', '18–29'])
            ->and(ConsultaRespuesta::query()->findOrFail($fuera)->anulada)->toBeTrue()
            ->and(ConsultaRespuesta::query()->findOrFail($normal)->firma)->toBe(ConsultaRespuesta::query()->findOrFail($igual)->firma)
            ->and(ConsultaRespuesta::query()->findOrFail($normal)->firma)->not->toBe(ConsultaRespuesta::query()->findOrFail($distinta)->firma);
    });

    it('la firma de lo convertido es igual a la de una respuesta nueva con las mismas opciones', function () {
        $admin = Usuario::factory()->admin()->create();
        $encuestador = Usuario::factory()->encuestador()->create();
        $barrio = Barrio::factory()->create();
        migrarPreguntas('down');
        $id = (int) DB::table('consultas')->insertGetId([
            'nombre' => 'Sondeo', 'candidatos' => json_encode(['Ana', 'Beto']), 'problemas' => json_encode(['Empleo', 'Vías']), 'creada_por' => $admin->id,
        ]);
        $antigua = respuestaAntigua($id, $encuestador->id, $barrio->id);
        migrarPreguntas('up');

        $preguntas = ConsultaPregunta::query()->where('consulta_id', $id)->with('opciones')->get();
        $respuesta = ConsultaRespuesta::query()->findOrFail($antigua);
        $valores = $respuesta->valores()->pluck('opcion_id', 'pregunta_id')->all();
        $nueva = ConsultaRespuesta::conValores([
            'consulta_id' => $id, 'encuestador_id' => $encuestador->id, 'barrio_id' => $barrio->id,
            'cliente_id' => fake()->uuid(), 'capturada_en' => now(), 'recibida_en' => now(),
        ], $valores);

        expect($preguntas)->toHaveCount(5)->and($nueva->firma)->toBe($respuesta->firma);
    });

    it('revertir devuelve las 5 preguntas fijas con lo respondido', function () {
        $admin = Usuario::factory()->admin()->create();
        $encuestador = Usuario::factory()->encuestador()->create();
        $barrio = Barrio::factory()->create();
        migrarPreguntas('down');
        $id = (int) DB::table('consultas')->insertGetId([
            'nombre' => 'Sondeo', 'candidatos' => json_encode(['Ana', 'Beto']), 'problemas' => json_encode(['Empleo', 'Vías']), 'candidato_propio' => 'Beto', 'creada_por' => $admin->id,
        ]);
        $respuesta = respuestaAntigua($id, $encuestador->id, $barrio->id, ['intencion' => 'Beto']);
        migrarPreguntas('up');

        migrarPreguntas('down');

        $consulta = DB::table('consultas')->where('id', $id)->first();
        expect(json_decode($consulta->candidatos, true))->toBe(['Ana', 'Beto'])
            ->and($consulta->candidato_propio)->toBe('Beto')
            ->and(DB::table('consulta_respuestas')->where('id', $respuesta)->value('intencion'))->toBe('Beto');

        migrarPreguntas('up');
    });

    it('no revierte si hay consultas que no caben en las 5 preguntas fijas', function () {
        Consulta::factory()->create();

        expect(fn () => migrarPreguntas('down'))->toThrow(RuntimeException::class, 'restaure el respaldo');
    });
});
