<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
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
    $consulta = Consulta::factory()->create([
        'candidatos' => ['Ana', 'Beto', 'En blanco', 'No sabe / No responde'],
        'problemas' => ['Empleo', 'Vías'],
    ]);
    $asignacion = ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id]);

    return ['consulta' => $consulta, 'encuestador' => $asignacion->encuestador, 'barrio' => $asignacion->barrio];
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
        'intencion' => 'Ana',
        'segunda' => 'Beto',
        'decision' => 'Puede cambiar',
        'problema' => 'Vías',
        'edad' => '18–29',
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
        expect($r->only(['consulta_id', 'encuestador_id', 'barrio_id', 'intencion', 'segunda', 'problema', 'cliente_id', 'anulada']))->toBe([
            'consulta_id' => $c['consulta']->id,
            'encuestador_id' => $c['encuestador']->id,
            'barrio_id' => $c['barrio']->id,
            'intencion' => 'Ana',
            'segunda' => 'Beto',
            'problema' => 'Vías',
            'cliente_id' => 'abc-12345-xyz',
            'anulada' => false,
        ])->and($r->decision->value)->toBe('Puede cambiar')
            ->and($r->edad->value)->toBe('18–29')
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

    it('reenviar el mismo cliente_id no duplica y responde repetida, aunque la consulta ya esté cerrada', function () {
        $c = campoAsignado();
        $datos = respuestaDe($c);
        enviarRespuesta($c['encuestador'], $datos)->assertCreated();
        $c['consulta']->update(['estado' => 'cerrada']);

        enviarRespuesta($c['encuestador'], $datos)->assertOk()->assertExactJson(['repetida' => true, 'hechas' => 1]);

        expect(ConsultaRespuesta::query()->count())->toBe(1);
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

    it('rechaza una consulta cerrada o que no existe', function (Closure $cambiar) {
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], respuestaDe($c, $cambiar($c)))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['consulta_id' => 'Esta consulta ya fue cerrada por el administrador.']);

        expect(ConsultaRespuesta::query()->count())->toBe(0);
    })->with([
        'cerrada' => [function (array $c): array {
            $c['consulta']->update(['estado' => 'cerrada']);

            return [];
        }],
        'no existe' => [fn (array $c): array => ['consulta_id' => 999999]],
    ]);

    it('rechaza un barrio que no le está asignado en esa consulta', function (Closure $barrio) {
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], respuestaDe($c, ['barrio_id' => $barrio($c)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['barrio_id' => 'Ese barrio no está asignado a usted en esta consulta.']);
    })->with([
        'otro barrio' => [fn (array $c): int => Barrio::factory()->create()->id],
        'asignado a otro encuestador' => [fn (array $c): int => ConsultaAsignacion::factory()->create(['consulta_id' => $c['consulta']->id])->barrio_id],
        'asignado en otra consulta' => [fn (array $c): int => ConsultaAsignacion::factory()->create(['encuestador_id' => $c['encuestador']->id])->barrio_id],
    ]);

    it('respeta el orden de RF-CON-12: consulta cerrada antes que una respuesta que falta', function () {
        $c = campoAsignado();
        $c['consulta']->update(['estado' => 'cerrada']);
        $datos = respuestaDe($c);
        unset($datos['edad']);

        enviarRespuesta($c['encuestador'], $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['consulta_id' => 'Esta consulta ya fue cerrada por el administrador.'])
            ->assertJsonMissingValidationErrors('edad');
    });

    it('una respuesta que falta es "Respuesta no válida" en su pregunta', function () {
        $c = campoAsignado();
        $datos = respuestaDe($c);
        unset($datos['problema']);

        enviarRespuesta($c['encuestador'], $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['problema' => 'Respuesta no válida en "Problema principal".']);
    });

    it('acepta un barrio asignado aunque esté inactivo', function () {
        $c = campoAsignado();
        $c['barrio']->update(['activo' => false]);

        enviarRespuesta($c['encuestador'], respuestaDe($c))->assertCreated();
    });

    it('cada respuesta debe estar entre las opciones de su pregunta', function (string $campo, string $valor, string $pregunta) {
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], respuestaDe($c, [$campo => $valor]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$campo => "Respuesta no válida en \"{$pregunta}\"."]);
    })->with([
        ['intencion', 'Carlos', 'Intención de voto'],
        ['intencion', 'Ninguna', 'Intención de voto'],
        ['segunda', 'No sabe / No responde', 'Segunda opción'],
        ['segunda', 'ana', 'Segunda opción'],
        ['decision', 'Indeciso', 'Qué tan decidido está'],
        ['problema', 'Salud', 'Problema principal'],
        ['edad', '18-29', 'Rango de edad'],
    ]);

    it('la segunda opción puede ser Ninguna o igual a la primera', function (string $segunda) {
        $c = campoAsignado();

        enviarRespuesta($c['encuestador'], respuestaDe($c, ['segunda' => $segunda]))->assertCreated();
    })->with(['Ninguna', 'Ana', 'En blanco']);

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
