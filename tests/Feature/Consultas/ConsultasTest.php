<?php

declare(strict_types=1);

use App\Enums\EstadoConsulta;
use App\Models\Candidato;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaOpcion;
use App\Models\ConsultaPregunta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\freezeTime;
use function Pest\Laravel\travelTo;

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosConsulta(array $cambios = []): array
{
    return [
        'nombre' => 'Sondeo octubre — San Martín',
        'preguntas' => [
            ['id' => null, 'texto' => '¿Por quién votaría?', 'opciones' => ['Ana Gómez', 'Beto Ruiz', 'En blanco'], 'principal' => true],
            ['id' => null, 'texto' => '¿Qué problema le preocupa?', 'opciones' => ['Empleo', 'Vías', 'Seguridad'], 'principal' => false],
        ],
        'opcion_campana' => 'Ana Gómez',
        ...$cambios,
    ];
}

/**
 * Las preguntas de una consulta como las envía el formulario de Configuración.
 *
 * @return list<array{id: int, texto: string, opciones: list<string>, principal: bool}>
 */
function preguntasActuales(Consulta $consulta): array
{
    return array_values($consulta->preguntas()->with('opciones')->get()->map(fn (ConsultaPregunta $p): array => [
        'id' => $p->id,
        'texto' => $p->texto,
        'opciones' => array_values($p->opciones->map(fn (ConsultaOpcion $o): string => $o->texto)->all()),
        'principal' => $p->principal,
    ])->all());
}

/**
 * @param  array<string, mixed>  $cambios
 * @return TestResponse<Response>
 */
function editarConsulta(Consulta $consulta, array $cambios = []): TestResponse
{
    return ingresarComo(adminConsultas())->from(route('consultas.show', $consulta))
        ->put(route('consultas.update', $consulta), datosConsulta(['preguntas' => preguntasActuales($consulta), 'opcion_campana' => null, ...$cambios]));
}

describe('RN-19 Solo el administrador', function () {
    it('los demás roles no entran a ninguna ruta de consultas (403)', function (string $rol) {
        $consulta = Consulta::factory()->create();
        $sesion = ingresarComo($rol === 'testigo' ? testigoQueReporta() : Usuario::factory()->{$rol}()->create());

        $sesion->get(route('consultas.index'))->assertForbidden();
        $sesion->get(route('consultas.show', $consulta))->assertForbidden();
        $sesion->post(route('consultas.store'), datosConsulta())->assertForbidden();
        $sesion->put(route('consultas.update', $consulta), datosConsulta())->assertForbidden();
        $sesion->post(route('consultas.estado', $consulta), ['estado' => 'cerrada'])->assertForbidden();
        $sesion->delete(route('consultas.destroy', $consulta))->assertForbidden();
        $sesion->post(route('consultas.recuperar', $consulta))->assertForbidden();

        expect(Consulta::query()->count())->toBe(1)
            ->and($consulta->refresh()->estado)->toBe(EstadoConsulta::Abierta);
    })->with(['coordinador', 'lider', 'testigo', 'encuestador']);

    it('una consulta que no existe responde 404', function () {
        ingresarComo(adminConsultas())->get(route('consultas.show', 999))->assertNotFound();
    });
});

describe('RF-CON-02 Listar', function () {
    it('muestra cada consulta con recibidas (sin anuladas), meta, encuestadores, preguntas y fecha, la más nueva primero', function () {
        freezeTime();
        $vieja = Consulta::factory()->create(['nombre' => 'Vieja', 'creada_en' => '2026-10-01 04:00:00+00']);
        $nueva = Consulta::factory()->cerrada()->create(['nombre' => 'Nueva', 'creada_en' => '2026-10-10 15:00:00+00']);
        $e1 = Usuario::factory()->encuestador()->create();
        $e2 = Usuario::factory()->encuestador()->create();
        ConsultaAsignacion::factory()->create(['consulta_id' => $nueva->id, 'encuestador_id' => $e1->id, 'meta' => 30]);
        ConsultaAsignacion::factory()->create(['consulta_id' => $nueva->id, 'encuestador_id' => $e1->id, 'meta' => 20]);
        ConsultaAsignacion::factory()->create(['consulta_id' => $nueva->id, 'encuestador_id' => $e2->id, 'meta' => 50]);
        ConsultaRespuesta::factory()->count(3)->create(['consulta_id' => $nueva->id]);
        ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $nueva->id]);

        ingresarComo(adminConsultas())->get(route('consultas.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Consultas/Index')
                ->where('consultas', [
                    ['id' => $nueva->id, 'nombre' => 'Nueva', 'estado' => 'cerrada', 'recibidas' => 3, 'meta' => 100, 'encuestadores' => 2, 'preguntas' => 2, 'por_revisar' => 0, 'creada' => '2026-10-10'],
                    // 04:00 UTC del 1 de octubre es el 30 de septiembre en Colombia.
                    ['id' => $vieja->id, 'nombre' => 'Vieja', 'estado' => 'abierta', 'recibidas' => 0, 'meta' => 0, 'encuestadores' => 0, 'preguntas' => 2, 'por_revisar' => 0, 'creada' => '2026-09-30'],
                ])
                ->where('hay_encuestadores', true));
    });

    it('avisa cuando aún no hay encuestadores activos', function () {
        Usuario::factory()->encuestador()->inactivo()->create();

        ingresarComo(adminConsultas())->get(route('consultas.index'))
            ->assertInertia(fn (Assert $p) => $p->where('consultas', [])->where('hay_encuestadores', false));
    });
});

describe('RF-CON-01 y RF-CON-03 Crear y editar', function () {
    it('propone la plantilla: los candidatos activos del E-14 y las preguntas de siempre, con la primera como principal', function () {
        Candidato::factory()->create(['nombre' => 'Segundo', 'orden' => 2]);
        Candidato::factory()->create(['nombre' => 'Primero', 'orden' => 1]);
        Candidato::factory()->create(['nombre' => 'Retirado', 'orden' => 3, 'activo' => false]);

        ingresarComo(adminConsultas())->get(route('consultas.index'))
            ->assertInertia(fn (Assert $p) => $p->where('plantilla', [
                ['id' => null, 'texto' => 'Si las elecciones fueran hoy, ¿por quién votaría?', 'opciones' => ['Primero', 'Segundo', 'En blanco', 'No sabe / No responde'], 'principal' => true],
                ['id' => null, 'texto' => '¿Y su segunda opción?', 'opciones' => ['Primero', 'Segundo', 'En blanco', 'Ninguna'], 'principal' => false],
                ['id' => null, 'texto' => '¿Qué tan decidido está?', 'opciones' => ['Totalmente decidido', 'Puede cambiar', 'No ha decidido'], 'principal' => false],
                ['id' => null, 'texto' => '¿Cuál es el problema más importante del municipio?', 'opciones' => ['Empleo', 'Vías', 'Seguridad', 'Salud', 'Educación', 'Servicios públicos', 'Otro'], 'principal' => false],
                ['id' => null, 'texto' => 'Rango de edad', 'opciones' => ['18–29', '30–44', '45–59', '60 o más'], 'principal' => false],
            ]));
    });

    it('crea la consulta abierta con sus preguntas en orden, la audita y abre Barrios y metas', function () {
        $admin = adminConsultas();

        $respuesta = ingresarComo($admin)->post(route('consultas.store'), datosConsulta([
            'nombre' => '  Sondeo   octubre ',
            'preguntas' => [
                ['texto' => '  ¿Por   quién? ', 'opciones' => [' Ana   Gómez ', '', 'Beto Ruiz', '   '], 'principal' => true],
                ['texto' => '¿Le gusta el parque?', 'opciones' => ['Sí', 'No'], 'principal' => false],
            ],
        ]));

        $consulta = Consulta::query()->sole();
        $respuesta->assertRedirect(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'metas']));
        expect($consulta->nombre)->toBe('Sondeo octubre')
            ->and($consulta->creada_por)->toBe($admin->id)
            ->and($consulta->estado)->toBe(EstadoConsulta::Abierta)
            ->and(array_map(fn (array $p) => [$p['texto'], $p['opciones'], $p['principal']], preguntasActuales($consulta)))->toBe([
                ['¿Por quién?', ['Ana Gómez', 'Beto Ruiz'], true],
                ['¿Le gusta el parque?', ['Sí', 'No'], false],
            ])
            ->and($consulta->load('preguntas.opciones')->opcionCampana()?->texto)->toBe('Ana Gómez')
            ->and(detallesDeAuditoria('consulta_creada'))->toBe(['Sondeo octubre']);
    });

    it('admite cualquier cantidad de preguntas y opciones hasta el tope, sin pregunta principal', function () {
        $opciones = array_map(fn (int $i) => "Opción {$i}", range(1, 50));
        $preguntas = array_map(fn (int $i) => ['texto' => "Pregunta {$i}", 'opciones' => $opciones, 'principal' => false], range(1, 50));

        ingresarComo(adminConsultas())->post(route('consultas.store'), datosConsulta(['preguntas' => $preguntas, 'opcion_campana' => null]))
            ->assertSessionHasNoErrors();

        $consulta = Consulta::query()->sole()->load('preguntas.opciones');
        expect($consulta->preguntas)->toHaveCount(50)
            ->and($consulta->preguntas->first()?->opciones)->toHaveCount(50)
            ->and($consulta->preguntaPrincipal())->toBeNull();
    });

    it('valida las preguntas y sus opciones', function (Closure $cambios, string $campo, string $mensaje) {
        ingresarComo(adminConsultas())->post(route('consultas.store'), datosConsulta($cambios()))
            ->assertSessionHasErrors([$campo => $mensaje]);

        expect(Consulta::query()->count())->toBe(0);
    })->with([
        'sin preguntas' => [fn () => ['preguntas' => [], 'opcion_campana' => null], 'preguntas', 'Escriba al menos una pregunta.'],
        'más de 50 preguntas' => [fn () => ['preguntas' => array_map(fn (int $i) => ['texto' => "P{$i}", 'opciones' => ['Sí', 'No']], range(1, 51)), 'opcion_campana' => null], 'preguntas', 'Máximo 50 preguntas.'],
        'pregunta sin texto' => [fn () => ['preguntas' => [['texto' => '  ', 'opciones' => ['Sí', 'No']]], 'opcion_campana' => null], 'preguntas.0.texto', 'Escriba el texto de la pregunta 1.'],
        'una sola opción' => [fn () => ['preguntas' => [['texto' => 'P', 'opciones' => ['Ana', ' ']]], 'opcion_campana' => null], 'preguntas.0.opciones', 'Escriba al menos 2 opciones en la pregunta 1.'],
        'más de 50 opciones' => [fn () => ['preguntas' => [['texto' => 'P', 'opciones' => array_map(fn (int $i) => "O{$i}", range(1, 51))]], 'opcion_campana' => null], 'preguntas.0.opciones', 'Máximo 50 opciones en la pregunta 1.'],
        'opción repetida sin distinguir mayúsculas' => [fn () => ['preguntas' => [['texto' => 'P', 'opciones' => ['Ana', 'Beto', 'ANA']]], 'opcion_campana' => null], 'preguntas.0.opciones', 'La opción "ANA" está repetida en la pregunta 1.'],
        'pregunta repetida sin distinguir mayúsculas' => [fn () => ['preguntas' => [['texto' => 'Edad', 'opciones' => ['A', 'B']], ['texto' => 'EDAD', 'opciones' => ['A', 'B']]], 'opcion_campana' => null], 'preguntas.1.texto', 'La pregunta 2 está repetida.'],
        'dos principales' => [fn () => ['preguntas' => [['texto' => 'A', 'opciones' => ['1', '2'], 'principal' => true], ['texto' => 'B', 'opciones' => ['1', '2'], 'principal' => true]], 'opcion_campana' => null], 'preguntas', 'Solo una pregunta puede ser la principal.'],
        'opción de la campaña fuera de la principal' => [fn () => ['opcion_campana' => 'Vías'], 'opcion_campana', 'La opción de la campaña debe estar en la pregunta principal.'],
        'opción de la campaña sin principal' => [fn () => ['preguntas' => [['texto' => 'A', 'opciones' => ['1', '2'], 'principal' => false]], 'opcion_campana' => '1'], 'opcion_campana', 'La opción de la campaña debe estar en la pregunta principal.'],
        'sin nombre' => [fn () => ['nombre' => '   '], 'nombre', 'El campo nombre es obligatorio.'],
    ]);

    it('una opción admite 120 caracteres, una pregunta 200 y el nombre 80', function () {
        $larga = fn (string $texto, string $opcion) => ['preguntas' => [['texto' => $texto, 'opciones' => ['Sí', $opcion], 'principal' => false]], 'opcion_campana' => null];

        ingresarComo(adminConsultas())->post(route('consultas.store'), datosConsulta(['nombre' => str_repeat('n', 81), ...$larga(str_repeat('p', 201), str_repeat('o', 121))]))
            ->assertSessionHasErrors(['nombre', 'preguntas.0.texto', 'preguntas.0.opciones.1']);

        ingresarComo(adminConsultas())->post(route('consultas.store'), datosConsulta(['nombre' => str_repeat('n', 80), ...$larga(str_repeat('p', 200), str_repeat('o', 120))]))
            ->assertSessionHasNoErrors();
    });

    it('edita por completo una consulta sin respuestas y lo audita con el nombre nuevo', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Viejo']);

        editarConsulta($consulta, [
            'nombre' => 'Nuevo',
            'preguntas' => [['id' => null, 'texto' => '¿Otra pregunta?', 'opciones' => ['Carla', 'Diego'], 'principal' => false]],
        ])
            ->assertRedirect(route('consultas.show', $consulta))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Consulta guardada']);

        expect(array_map(fn (array $p) => [$p['texto'], $p['opciones']], preguntasActuales($consulta)))->toBe([['¿Otra pregunta?', ['Carla', 'Diego']]])
            ->and(detallesDeAuditoria('consulta_editada'))->toBe(['Nuevo']);
    });

    it('al editar conserva las filas de lo que sigue, para que valgan las respuestas guardadas sin señal', function () {
        $consulta = consultaConPreguntas(['A' => ['Sí', 'No'], 'B' => ['Uno', 'Dos']]);
        $preguntas = preguntasActuales($consulta);
        $opcion = ConsultaOpcion::query()->where('pregunta_id', $preguntas[0]['id'])->where('texto', 'Sí')->value('id');

        editarConsulta($consulta, ['preguntas' => [
            ['id' => $preguntas[1]['id'], 'texto' => 'B cambiada', 'opciones' => ['Dos', 'Tres'], 'principal' => false],
            ['id' => $preguntas[0]['id'], 'texto' => 'A', 'opciones' => ['No', 'Sí', 'Tal vez'], 'principal' => true],
        ]])->assertSessionHasNoErrors();

        $despues = preguntasActuales($consulta);
        expect(array_column($despues, 'id'))->toBe([$preguntas[1]['id'], $preguntas[0]['id']])
            ->and($despues[0]['opciones'])->toBe(['Dos', 'Tres'])
            ->and($despues[1]['opciones'])->toBe(['No', 'Sí', 'Tal vez'])
            ->and(ConsultaOpcion::query()->where('pregunta_id', $preguntas[0]['id'])->where('texto', 'Sí')->value('id'))->toBe($opcion);
    });

    it('con respuestas, aun anuladas o por revisar, no cambia lo existente ni agrega preguntas', function (Closure $cambio) {
        $consulta = consultaConPreguntas(['A' => ['Sí', 'No'], 'B' => ['Uno', 'Dos']]);
        ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $consulta->id]);
        $antes = preguntasActuales($consulta);

        editarConsulta($consulta, ['preguntas' => $cambio($antes)])
            ->assertSessionHasErrors(['preguntas' => 'La consulta ya tiene respuestas: puede agregar opciones y reordenar, pero no cambiar ni quitar lo existente, ni agregar preguntas.']);

        expect(preguntasActuales($consulta))->toBe($antes);
    })->with([
        'quitar una opción' => [fn (array $p) => [['id' => $p[0]['id'], 'texto' => 'A', 'opciones' => ['Sí', 'Otra'], 'principal' => true], $p[1]]],
        'renombrar una opción' => [fn (array $p) => [['id' => $p[0]['id'], 'texto' => 'A', 'opciones' => ['Sí', 'Nop'], 'principal' => true], $p[1]]],
        'cambiar mayúsculas de una opción' => [fn (array $p) => [['id' => $p[0]['id'], 'texto' => 'A', 'opciones' => ['sí', 'No'], 'principal' => true], $p[1]]],
        'cambiar el texto de una pregunta' => [fn (array $p) => [['id' => $p[0]['id'], 'texto' => 'A cambiada', 'opciones' => ['Sí', 'No'], 'principal' => true], $p[1]]],
        'quitar una pregunta' => [fn (array $p) => [$p[0]]],
        'agregar una pregunta' => [fn (array $p) => [...$p, ['id' => null, 'texto' => 'C', 'opciones' => ['1', '2'], 'principal' => false]]],
    ]);

    it('no acepta la misma pregunta dos veces ni toca una pregunta de otra consulta', function () {
        $consulta = consultaConPreguntas(['A' => ['Sí', 'No']]);
        $otra = consultaConPreguntas(['Ajena' => ['Uno', 'Dos']]);
        [$a] = preguntasActuales($consulta);
        [$ajena] = preguntasActuales($otra);

        editarConsulta($consulta, ['preguntas' => [$a, [...$a, 'texto' => 'B']]])
            ->assertSessionHasErrors(['preguntas' => 'Una pregunta llegó dos veces. Recargue la página y vuelva a intentarlo.']);
        editarConsulta($consulta, ['preguntas' => [['id' => $ajena['id'], 'texto' => 'Nueva', 'opciones' => ['1', '2'], 'principal' => false]]])
            ->assertSessionHasNoErrors();

        expect(preguntasActuales($otra))->toBe([$ajena])
            ->and(array_column(preguntasActuales($consulta), 'texto'))->toBe(['Nueva']);
    });

    it('con respuestas sí agrega opciones, reordena y cambia la pregunta principal y la opción de la campaña', function () {
        $consulta = consultaConPreguntas(['A' => ['Sí', 'No'], 'B' => ['Uno', 'Dos']], 'A', 'Sí');
        ConsultaRespuesta::factory()->create(['consulta_id' => $consulta->id]);
        [$a, $b] = preguntasActuales($consulta);

        editarConsulta($consulta, [
            'nombre' => 'Sondeo',
            'preguntas' => [
                ['id' => $b['id'], 'texto' => 'B', 'opciones' => ['Tres', 'Dos', 'Uno'], 'principal' => true],
                ['id' => $a['id'], 'texto' => 'A', 'opciones' => ['No', 'Sí'], 'principal' => false],
            ],
            'opcion_campana' => 'Dos',
        ])->assertSessionHasNoErrors();

        $consulta = Consulta::query()->findOrFail($consulta->id)->load('preguntas.opciones');
        expect(array_map(fn (array $p) => [$p['texto'], $p['opciones'], $p['principal']], preguntasActuales($consulta)))->toBe([
            ['B', ['Tres', 'Dos', 'Uno'], true],
            ['A', ['No', 'Sí'], false],
        ])->and($consulta->opcionCampana()?->texto)->toBe('Dos');
    });

    it('la página de la consulta trae sus datos, sus preguntas, si tiene respuestas y la pestaña pedida', function (?string $pedida, string $pestana) {
        $consulta = consultaConPreguntas(['A' => ['Sí', 'No']], 'A', 'Sí', ['nombre' => 'Sondeo', 'creada_en' => '2026-10-10 15:00:00+00']);

        ingresarComo(adminConsultas())->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => $pedida]))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Consultas/Show')
                ->where('pestana', $pestana)
                ->where('consulta.id', $consulta->id)
                ->where('consulta.nombre', 'Sondeo')
                ->where('consulta.estado', 'abierta')
                ->where('consulta.preguntas', preguntasActuales($consulta))
                ->where('consulta.opcion_campana', 'Sí')
                ->where('consulta.creada', '2026-10-10')
                ->where('consulta.tiene_respuestas', false));
    })->with([
        'por defecto, Trabajo de campo' => [null, 'campo'],
        'Configuración' => ['configuracion', 'configuracion'],
        'Barrios y metas' => ['metas', 'metas'],
        'una que no existe' => ['otra', 'campo'],
    ]);
});

describe('RF-CON-04 Cerrar, reabrir y eliminar', function () {
    it('cerrar fija cerrada_en y conserva la primera; reabrir la borra; ambos se auditan', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo']);
        $sesion = ingresarComo(adminConsultas())->from(route('consultas.show', $consulta));

        travelTo('2026-10-20 10:00:00');
        $sesion->post(route('consultas.estado', $consulta), ['estado' => 'cerrada'])
            ->assertRedirect(route('consultas.show', $consulta))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Consulta cerrada']);
        travelTo('2026-10-21 10:00:00');
        $sesion->post(route('consultas.estado', $consulta), ['estado' => 'cerrada']);

        expect($consulta->refresh()->estado)->toBe(EstadoConsulta::Cerrada)
            ->and($consulta->cerrada_en?->toDateTimeString())->toBe('2026-10-20 10:00:00')
            ->and(detallesDeAuditoria('consulta_cerrada'))->toBe(['Sondeo']);

        ingresarComo(adminConsultas())->from(route('consultas.show', $consulta))
            ->post(route('consultas.estado', $consulta), ['estado' => 'abierta'])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Consulta reabierta']);

        expect($consulta->refresh()->estado)->toBe(EstadoConsulta::Abierta)
            ->and($consulta->cerrada_en)->toBeNull()
            ->and(detallesDeAuditoria('consulta_reabierta'))->toBe(['Sondeo']);
    });

    it('rechaza un estado que no existe', function () {
        $consulta = Consulta::factory()->create();

        ingresarComo(adminConsultas())->post(route('consultas.estado', $consulta), ['estado' => 'borrador'])
            ->assertSessionHasErrors('estado');
    });

    it('una consulta cerrada se puede editar', function () {
        $consulta = Consulta::factory()->cerrada()->create();

        editarConsulta($consulta, ['nombre' => 'Editada'])->assertSessionHasNoErrors();

        expect($consulta->refresh()->nombre)->toBe('Editada')
            ->and($consulta->estado)->toBe(EstadoConsulta::Cerrada);
    });

    it('eliminar borra las asignaciones y deja de mostrarla, pero conserva sus preguntas', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo']);
        ConsultaAsignacion::factory()->count(2)->create(['consulta_id' => $consulta->id]);

        ingresarComo(adminConsultas())->from(route('consultas.show', $consulta))
            ->delete(route('consultas.destroy', $consulta))
            ->assertRedirect(route('consultas.index'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Consulta eliminada']);

        expect(Consulta::query()->count())->toBe(0)
            ->and(Consulta::query()->withTrashed()->count())->toBe(1)
            ->and(ConsultaPregunta::query()->where('consulta_id', $consulta->id)->count())->toBe(2)
            ->and(ConsultaAsignacion::query()->count())->toBe(0)
            ->and(detallesDeAuditoria('consulta_eliminada'))->toBe(['Sondeo']);

        ingresarComo(adminConsultas())->get(route('consultas.show', $consulta))->assertNotFound();
    });

    it('no elimina una consulta con respuestas, aunque estén anuladas', function () {
        $consulta = Consulta::factory()->create();
        ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $consulta->id]);

        ingresarComo(adminConsultas())->from(route('consultas.show', $consulta))
            ->delete(route('consultas.destroy', $consulta))
            ->assertSessionHasErrors(['consulta' => 'La consulta ya tiene respuestas. Ciérrela en lugar de eliminarla.']);

        expect(Consulta::query()->count())->toBe(1)
            ->and(detallesDeAuditoria('consulta_eliminada'))->toBe([]);
    });
});
