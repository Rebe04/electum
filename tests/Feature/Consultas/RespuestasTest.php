<?php

declare(strict_types=1);

use App\Enums\EstadoRevision;
use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaOpcion;
use App\Models\ConsultaPregunta;
use App\Models\ConsultaRespuesta;
use App\Models\ConsultaRevision;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\freezeTime;
use function Pest\Laravel\postJson;

/** @return array{consulta: Consulta, encuestador: Usuario, barrio: Barrio} */
function campoAsignado(): array
{
    $consulta = consultaConPreguntas([
        'Intención' => ['Ana', 'Beto', 'En blanco'],
        'Problema' => ['Empleo', 'Vías'],
    ]);
    $asignacion = ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id]);

    return ['consulta' => $consulta, 'encuestador' => $asignacion->encuestador, 'barrio' => $asignacion->barrio];
}

/**
 * Los ids que envía el celular: `{id de pregunta: id de opción}`.
 *
 * @param  array<string, string>  $elegidas  texto de la pregunta ⇒ texto de la opción
 * @return array<int, string>
 */
function idsDeOpciones(Consulta $consulta, array $elegidas): array
{
    $ids = [];

    foreach ($consulta->preguntas()->with('opciones')->get() as $pregunta) {
        if (isset($elegidas[$pregunta->texto])) {
            $ids[$pregunta->id] = (string) $pregunta->opciones->firstWhere('texto', $elegidas[$pregunta->texto])?->id;
        }
    }

    return $ids;
}

/**
 * @param  array{consulta: Consulta, encuestador: Usuario, barrio: Barrio}  $c
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function respuestaDe(array $c, array $cambios = []): array
{
    return [
        'cliente_id' => (string) Str::uuid(),
        'consulta_id' => $c['consulta']->id,
        'barrio_id' => $c['barrio']->id,
        'respuestas' => idsDeOpciones($c['consulta'], ['Intención' => 'Ana', 'Problema' => 'Vías']),
        'capturada_en' => now()->toIso8601String(),
        ...$cambios,
    ];
}

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function enviarRespuesta(Usuario $encuestador, array $datos): TestResponse
{
    return ingresarComo($encuestador)->postJson(route('respuestas.store'), $datos);
}

describe('RF-CON-12 Registrar respuesta', function () {
    it('guarda la respuesta anónima con la hora del celular y responde cuántas lleva en ese barrio', function () {
        freezeTime();
        $c = campoAsignado();
        $captura = now()->subHours(3)->startOfSecond();

        enviarRespuesta($c['encuestador'], respuestaDe($c, ['cliente_id' => 'ABC-12345-xyz', 'capturada_en' => $captura->toIso8601String()]))
            ->assertCreated()
            ->assertExactJson(['hechas' => 1]);

        $r = ConsultaRespuesta::query()->sole();
        expect($r->only(['consulta_id', 'encuestador_id', 'barrio_id', 'cliente_id', 'anulada']))->toBe([
            'consulta_id' => $c['consulta']->id,
            'encuestador_id' => $c['encuestador']->id,
            'barrio_id' => $c['barrio']->id,
            'cliente_id' => 'abc-12345-xyz',
            'anulada' => false,
        ])->and($r->valores()->with('opcion')->get()->map(fn ($v) => $v->opcion->texto)->sort()->values()->all())->toBe(['Ana', 'Vías'])
            ->and($r->capturada_en->equalTo($captura))->toBeTrue()
            ->and($r->recibida_en->equalTo(now()->startOfSecond()))->toBeTrue();
    });

    it('no guarda ningún dato de quien responde aunque lo envíen (anonimato, RN-19)', function () {
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], respuestaDe($c, [
            'nombre' => 'Pedro Pérez', 'cedula' => '123456', 'telefono' => '3001234567', 'latitud' => 4.1, 'longitud' => -73.6, 'direccion' => 'Calle 1',
        ]))->assertCreated();

        $guardada = ConsultaRespuesta::query()->sole()->getAttributes();
        $texto = (string) json_encode($guardada);
        expect(str_contains($texto, 'Pedro') || str_contains($texto, '123456') || str_contains($texto, '3001234567'))->toBeFalse()
            ->and(array_keys($guardada))->toEqualCanonicalizing(Schema::getColumnListing('consulta_respuestas'));
    });

    it('rechaza texto en las claves: las respuestas solo son opciones (RN-19)', function () {
        $c = campoAsignado();

        $pregunta = $c['consulta']->preguntas()->value('id');

        foreach ([
            ['nombre' => 'Pedro Pérez'],
            [(string) $pregunta => 'Pedro Pérez, cédula 123456'],
            ['intencion' => str_repeat('x', 61)],
        ] as $respuestas) {
            enviarRespuesta($c['encuestador'], respuestaDe($c, ['respuestas' => $respuestas]))
                ->assertUnprocessable()->assertJsonValidationErrors('respuestas');
        }

        expect(ConsultaRevision::query()->count())->toBe(0);
    });

    it('reenviar el mismo cliente_id no duplica y responde repetida, aunque la consulta ya esté cerrada', function () {
        $c = campoAsignado();
        $datos = respuestaDe($c);
        enviarRespuesta($c['encuestador'], $datos)->assertCreated();
        $c['consulta']->update(['estado' => 'cerrada']);

        enviarRespuesta($c['encuestador'], $datos)->assertOk()->assertExactJson(['repetida' => true, 'hechas' => 1]);

        expect(ConsultaRespuesta::query()->count())->toBe(1)
            ->and(ConsultaRevision::query()->count())->toBe(0);
    });

    it('el cliente_id de otro encuestador no se acepta como suyo', function () {
        $c = campoAsignado();
        $datos = respuestaDe($c);
        enviarRespuesta($c['encuestador'], $datos)->assertCreated();
        $otro = ConsultaAsignacion::factory()->create(['consulta_id' => $c['consulta']->id, 'barrio_id' => $c['barrio']->id])->encuestador;

        enviarRespuesta($otro, $datos)->assertUnprocessable()->assertJsonValidationErrors('cliente_id');

        expect(ConsultaRespuesta::query()->count())->toBe(1);
    });

    it('exige un cliente_id válido', function (mixed $cliente) {
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], respuestaDe($c, ['cliente_id' => $cliente]))
            ->assertUnprocessable()->assertJsonValidationErrors('cliente_id');
    })->with([null, 'corto', 'con espacios 123', str_repeat('a', 65)]);

    it('una consulta que no existe o un envío sin forma son errores de validación: el celular los conserva', function (Closure $cambios, string $campo) {
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], respuestaDe($c, $cambios()))
            ->assertUnprocessable()->assertJsonValidationErrors($campo);

        expect(ConsultaRespuesta::query()->count())->toBe(0)
            ->and(ConsultaRevision::query()->count())->toBe(0);
    })->with([
        'no existe' => [fn () => ['consulta_id' => 999999], 'consulta_id'],
        'sin respuestas' => [fn () => ['respuestas' => null], 'respuestas'],
        'más de 50' => [fn () => ['respuestas' => array_fill(1, 51, '1')], 'respuestas'],
    ]);

    it('acepta un barrio asignado aunque esté inactivo', function () {
        $c = campoAsignado();
        $c['barrio']->update(['activo' => false]);

        enviarRespuesta($c['encuestador'], respuestaDe($c))->assertCreated();
    });

    it('una hora de captura inválida, de más de 10 minutos en el futuro o de hace más de 15 días usa la del servidor', function (mixed $captura) {
        freezeTime();
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], respuestaDe($c, ['capturada_en' => is_callable($captura) ? $captura() : $captura]))->assertCreated();

        expect(ConsultaRespuesta::query()->sole()->capturada_en->equalTo(now()->startOfSecond()))->toBeTrue();
    })->with([
        'hace 20 días' => [fn () => now()->subDays(20)->toIso8601String()],
        '11 minutos en el futuro' => [fn () => now()->addMinutes(11)->toIso8601String()],
        'no es una fecha' => ['ayer'],
        'vacía' => [null],
    ]);

    it('acepta una captura de hace 14 días o de 9 minutos en el futuro', function (Closure $captura) {
        freezeTime();
        $c = campoAsignado();
        $hora = CarbonImmutable::instance($captura())->startOfSecond();

        enviarRespuesta($c['encuestador'], respuestaDe($c, ['capturada_en' => $hora->toIso8601String()]))->assertCreated();

        expect(ConsultaRespuesta::query()->sole()->capturada_en->equalTo($hora))->toBeTrue();
    })->with([
        'hace 14 días' => [fn () => now()->subDays(14)],
        '9 minutos en el futuro' => [fn () => now()->addMinutes(9)],
    ]);

    it('el envío 41 en un minuto responde 429 con el aviso, sin guardar', function () {
        $c = campoAsignado();

        for ($i = 0; $i < 40; $i++) {
            enviarRespuesta($c['encuestador'], respuestaDe($c))->assertCreated();
        }

        enviarRespuesta($c['encuestador'], respuestaDe($c))
            ->assertTooManyRequests()
            ->assertJson(['message' => 'Demasiados envíos seguidos. Espere un momento.']);

        expect(ConsultaRespuesta::query()->count())->toBe(40);
    });

    it('el límite es por usuario y no comparte contador con el cambio de clave', function () {
        $c = campoAsignado();

        for ($i = 0; $i < 40; $i++) {
            enviarRespuesta($c['encuestador'], respuestaDe($c));
        }

        $otro = ConsultaAsignacion::factory()->create(['consulta_id' => $c['consulta']->id, 'barrio_id' => $c['barrio']->id])->encuestador;
        enviarRespuesta($otro, respuestaDe($c))->assertCreated();
        ingresarComo($c['encuestador'])->put(route('clave.update'), [])->assertSessionHasErrors();
    });

    it('cuenta en hechas solo sus respuestas no anuladas de ese barrio en esa consulta', function () {
        $c = campoAsignado();
        ConsultaRespuesta::factory()->count(2)->create(['consulta_id' => $c['consulta']->id, 'encuestador_id' => $c['encuestador']->id, 'barrio_id' => $c['barrio']->id]);
        ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $c['consulta']->id, 'encuestador_id' => $c['encuestador']->id, 'barrio_id' => $c['barrio']->id]);
        ConsultaRespuesta::factory()->create(['consulta_id' => $c['consulta']->id, 'barrio_id' => $c['barrio']->id]);

        enviarRespuesta($c['encuestador'], respuestaDe($c))->assertCreated()->assertExactJson(['hechas' => 3]);
    });

    it('solo el encuestador registra respuestas (403)', function (string $rol) {
        $c = campoAsignado();

        enviarRespuesta(Usuario::factory()->{$rol}()->create(), respuestaDe($c))->assertForbidden();
    })->with(['admin', 'coordinador', 'lider']);

    it('sin sesión responde 401 y no guarda', function () {
        $c = campoAsignado();

        postJson(route('respuestas.store'), respuestaDe($c))->assertUnauthorized();

        expect(ConsultaRespuesta::query()->count())->toBe(0);
    });
});

describe('RF-CON-12 Lo que no se puede contar no se bota: queda por revisar (RF-CON-13)', function () {
    it('guarda la respuesta por revisar con su motivo y responde que el celular ya la puede borrar', function (Closure $preparar, string $motivo) {
        freezeTime();
        $c = campoAsignado();
        $cambios = $preparar($c);
        $datos = respuestaDe($c, ['cliente_id' => 'cliente-por-revisar', ...$cambios]);

        enviarRespuesta($c['encuestador'], $datos)
            ->assertOk()
            ->assertJson(['por_revisar' => true, 'motivo' => $motivo]);

        $revision = ConsultaRevision::query()->sole();
        expect(ConsultaRespuesta::query()->count())->toBe(0)
            ->and($revision->estado)->toBe(EstadoRevision::PorRevisar)
            ->and($revision->motivo)->toBe($motivo)
            ->and($revision->cliente_id)->toBe('cliente-por-revisar')
            ->and($revision->encuestador_id)->toBe($c['encuestador']->id)
            ->and($revision->respuestas)->toEqual($datos['respuestas']);
    })->with([
        'consulta cerrada' => [function (array $c): array {
            $c['consulta']->update(['estado' => 'cerrada']);

            return [];
        }, 'Esta consulta ya fue cerrada por el administrador.'],
        'consulta eliminada' => [function (array $c): array {
            $c['consulta']->delete();

            return [];
        }, 'Esta consulta ya fue cerrada por el administrador.'],
        'otro barrio' => [fn (array $c): array => ['barrio_id' => Barrio::factory()->create()->id], 'Ese barrio no está asignado a usted en esta consulta.'],
        'barrio asignado a otro encuestador' => [fn (array $c): array => ['barrio_id' => ConsultaAsignacion::factory()->create(['consulta_id' => $c['consulta']->id])->barrio_id], 'Ese barrio no está asignado a usted en esta consulta.'],
        'barrio asignado en otra consulta' => [fn (array $c): array => ['barrio_id' => ConsultaAsignacion::factory()->create(['encuestador_id' => $c['encuestador']->id])->barrio_id], 'Ese barrio no está asignado a usted en esta consulta.'],
        'opción de otra pregunta' => [fn (array $c): array => ['respuestas' => array_replace(
            idsDeOpciones($c['consulta'], ['Intención' => 'Ana', 'Problema' => 'Vías']),
            [$c['consulta']->preguntas()->where('texto', 'Intención')->value('id') => (string) ConsultaOpcion::query()->where('texto', 'Vías')->value('id')],
        )], 'Respuesta no válida en "Intención".'],
        'una pregunta sin responder' => [fn (array $c): array => ['respuestas' => idsDeOpciones($c['consulta'], ['Intención' => 'Ana'])], 'Respuesta no válida en "Problema".'],
        'una pregunta que ya no existe' => [fn (array $c): array => ['respuestas' => idsDeOpciones($c['consulta'], ['Intención' => 'Ana', 'Problema' => 'Vías']) + [999999 => '1']], 'Las respuestas no coinciden con las preguntas actuales.'],
    ]);

    it('el orden de RF-CON-12: la consulta cerrada es el motivo, aunque falte una respuesta', function () {
        $c = campoAsignado();
        $c['consulta']->update(['estado' => 'cerrada']);

        enviarRespuesta($c['encuestador'], respuestaDe($c, ['respuestas' => []]))
            ->assertOk()->assertJson(['motivo' => 'Esta consulta ya fue cerrada por el administrador.']);
    });

    it('un barrio que ya no existe queda vacío, sin perder la respuesta', function () {
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], respuestaDe($c, ['barrio_id' => 999999]))->assertOk()->assertJson(['por_revisar' => true]);

        expect(ConsultaRevision::query()->sole()->barrio_id)->toBeNull();
    });

    it('el reintento de una respuesta por revisar no la duplica y repite el motivo', function () {
        $c = campoAsignado();
        $c['consulta']->update(['estado' => 'cerrada']);
        $datos = respuestaDe($c);
        enviarRespuesta($c['encuestador'], $datos)->assertOk();

        enviarRespuesta($c['encuestador'], $datos)->assertOk()
            ->assertJson(['repetida' => true, 'por_revisar' => true, 'motivo' => 'Esta consulta ya fue cerrada por el administrador.']);

        expect(ConsultaRevision::query()->count())->toBe(1);
    });

    it('el cliente_id de una por revisar de otro encuestador no se acepta como suyo', function () {
        $c = campoAsignado();
        $c['consulta']->update(['estado' => 'cerrada']);
        $datos = respuestaDe($c);
        enviarRespuesta($c['encuestador'], $datos)->assertOk();

        enviarRespuesta(Usuario::factory()->encuestador()->create(), $datos)
            ->assertUnprocessable()->assertJsonValidationErrors('cliente_id');
    });
});

describe('RF-CON-12 Celulares con la versión anterior', function () {
    /**
     * Una consulta que venía de la versión anterior: sus 5 preguntas tienen clave.
     *
     * @return array{consulta: Consulta, encuestador: Usuario, barrio: Barrio}
     */
    function consultaDeLaVersionAnterior(): array
    {
        $consulta = consultaConPreguntas([
            'Intención' => ['Ana', 'Beto'],
            'Segunda' => ['Ana', 'Ninguna'],
            'Decisión' => ['Puede cambiar', 'No ha decidido'],
            'Problema' => ['Empleo', 'Vías'],
            'Edad' => ['18–29', '30–44'],
        ]);

        foreach (['Intención' => 'intencion', 'Segunda' => 'segunda', 'Decisión' => 'decision', 'Problema' => 'problema', 'Edad' => 'edad'] as $texto => $clave) {
            ConsultaPregunta::query()->where('consulta_id', $consulta->id)->where('texto', $texto)->update(['clave' => $clave]);
        }

        $asignacion = ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id]);

        return ['consulta' => $consulta, 'encuestador' => $asignacion->encuestador, 'barrio' => $asignacion->barrio];
    }

    it('acepta las 5 respuestas sueltas, con el texto de la opción', function () {
        $c = consultaDeLaVersionAnterior();

        enviarRespuesta($c['encuestador'], [
            'cliente_id' => (string) Str::uuid(), 'consulta_id' => $c['consulta']->id, 'barrio_id' => $c['barrio']->id,
            'intencion' => 'Beto', 'segunda' => 'Ninguna', 'decision' => 'Puede cambiar', 'problema' => 'Vías', 'edad' => '30–44',
        ])->assertCreated();

        expect(ConsultaRespuesta::query()->sole()->valores()->with('opcion')->get()->map(fn ($v) => $v->opcion->texto)->sort()->values()->all())
            ->toBe(['30–44', 'Beto', 'Ninguna', 'Puede cambiar', 'Vías']);
    });

    it('acepta lo guardado en el celular antes de actualizar, que llega dentro de respuestas', function () {
        $c = consultaDeLaVersionAnterior();

        enviarRespuesta($c['encuestador'], respuestaDe($c, ['respuestas' => [
            'intencion' => 'Ana', 'segunda' => 'Ana', 'decision' => 'No ha decidido', 'problema' => 'Empleo', 'edad' => '18–29',
        ]]))->assertCreated();
    });

    it('lo que no coincide con las opciones queda por revisar', function () {
        $c = consultaDeLaVersionAnterior();

        enviarRespuesta($c['encuestador'], [
            'cliente_id' => (string) Str::uuid(), 'consulta_id' => $c['consulta']->id, 'barrio_id' => $c['barrio']->id,
            'intencion' => 'Carlos', 'segunda' => 'Ninguna', 'decision' => 'Puede cambiar', 'problema' => 'Vías', 'edad' => '30–44',
        ])->assertOk()->assertJson(['por_revisar' => true, 'motivo' => 'Respuesta no válida en "Intención".']);

        expect(ConsultaRevision::query()->sole()->respuestas['intencion'])->toBe('Carlos');
    });

    it('en una consulta nueva, sin claves, el formato anterior queda por revisar', function () {
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], [
            'cliente_id' => (string) Str::uuid(), 'consulta_id' => $c['consulta']->id, 'barrio_id' => $c['barrio']->id,
            'intencion' => 'Ana', 'segunda' => 'Ana', 'decision' => 'Puede cambiar', 'problema' => 'Vías', 'edad' => '30–44',
        ])->assertOk()->assertJson(['por_revisar' => true]);
    });
});
