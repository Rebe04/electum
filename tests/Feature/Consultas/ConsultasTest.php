<?php

declare(strict_types=1);

use App\Enums\EstadoConsulta;
use App\Models\Candidato;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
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
        'candidatos' => ['Ana Gómez', 'Beto Ruiz', 'En blanco', 'No sabe / No responde'],
        'problemas' => ['Empleo', 'Vías', 'Seguridad'],
        'candidato_propio' => 'Ana Gómez',
        ...$cambios,
    ];
}

function adminConsultas(): Usuario
{
    return Usuario::query()->where('codigo', 'A-901')->first() ?? Usuario::factory()->admin()->create(['codigo' => 'A-901']);
}

/**
 * @param  array<string, mixed>  $cambios
 * @return TestResponse<Response>
 */
function editarConsulta(Consulta $consulta, array $cambios = []): TestResponse
{
    return ingresarComo(adminConsultas())->from(route('consultas.show', $consulta))
        ->put(route('consultas.update', $consulta), datosConsulta($cambios));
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

        expect(Consulta::query()->count())->toBe(1)
            ->and($consulta->refresh()->estado)->toBe(EstadoConsulta::Abierta);
    })->with(['coordinador', 'lider', 'testigo', 'encuestador']);

    it('una consulta que no existe responde 404', function () {
        ingresarComo(adminConsultas())->get(route('consultas.show', 999))->assertNotFound();
    });
});

describe('RF-CON-02 Listar', function () {
    it('muestra cada consulta con recibidas (sin anuladas), meta, encuestadores y fecha, la más nueva primero', function () {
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
                    ['id' => $nueva->id, 'nombre' => 'Nueva', 'estado' => 'cerrada', 'recibidas' => 3, 'meta' => 100, 'encuestadores' => 2, 'creada' => '2026-10-10'],
                    // 04:00 UTC del 1 de octubre es el 30 de septiembre en Colombia.
                    ['id' => $vieja->id, 'nombre' => 'Vieja', 'estado' => 'abierta', 'recibidas' => 0, 'meta' => 0, 'encuestadores' => 0, 'creada' => '2026-09-30'],
                ])
                ->where('hay_encuestadores', true));
    });

    it('avisa cuando aún no hay encuestadores activos', function () {
        Usuario::factory()->encuestador()->inactivo()->create();

        ingresarComo(adminConsultas())->get(route('consultas.index'))
            ->assertInertia(fn (Assert $p) => $p->where('consultas', [])->where('hay_encuestadores', false));
    });
});

describe('RF-CON-03 Crear y editar', function () {
    it('propone los candidatos activos del E-14 más En blanco y No sabe / No responde, y los 7 problemas', function () {
        Candidato::factory()->create(['nombre' => 'Segundo', 'orden' => 2]);
        Candidato::factory()->create(['nombre' => 'Primero', 'orden' => 1]);
        Candidato::factory()->create(['nombre' => 'Retirado', 'orden' => 3, 'activo' => false]);

        ingresarComo(adminConsultas())->get(route('consultas.index'))
            ->assertInertia(fn (Assert $p) => $p->where('iniciales', [
                'candidatos' => ['Primero', 'Segundo', 'En blanco', 'No sabe / No responde'],
                'problemas' => ['Empleo', 'Vías', 'Seguridad', 'Salud', 'Educación', 'Servicios públicos', 'Otro'],
            ]));
    });

    it('crea la consulta abierta, la audita y abre Barrios y metas', function () {
        $admin = adminConsultas();

        $respuesta = ingresarComo($admin)->post(route('consultas.store'), datosConsulta([
            'nombre' => '  Sondeo   octubre ',
            'candidatos' => [' Ana   Gómez ', '', 'Beto Ruiz', '   '],
        ]));

        $consulta = Consulta::query()->sole();
        $respuesta->assertRedirect(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'metas']));
        expect($consulta->only(['nombre', 'candidatos', 'problemas', 'candidato_propio', 'creada_por']))->toBe([
            'nombre' => 'Sondeo octubre',
            'candidatos' => ['Ana Gómez', 'Beto Ruiz'],
            'problemas' => ['Empleo', 'Vías', 'Seguridad'],
            'candidato_propio' => 'Ana Gómez',
            'creada_por' => $admin->id,
        ])->and($consulta->estado)->toBe(EstadoConsulta::Abierta)
            ->and(detallesDeAuditoria('consulta_creada'))->toBe(['Sondeo octubre']);
    });

    it('valida las opciones de cada lista', function (array $cambios, string $campo, string $mensaje) {
        ingresarComo(adminConsultas())->post(route('consultas.store'), datosConsulta($cambios))
            ->assertSessionHasErrors([$campo => $mensaje]);

        expect(Consulta::query()->count())->toBe(0);
    })->with([
        'una sola opción' => [['candidatos' => ['Ana', ' ']], 'candidatos', 'Escriba al menos 2 opciones en "Candidatos".'],
        'sin problemas' => [['problemas' => []], 'problemas', 'Escriba al menos 2 opciones en "Problemas".'],
        'más de 15' => [['problemas' => array_map(fn (int $i) => "Problema {$i}", range(1, 16))], 'problemas', 'Máximo 15 opciones en "Problemas".'],
        'repetida sin distinguir mayúsculas' => [['candidatos' => ['Ana', 'Beto', 'ANA']], 'candidatos', 'La opción "ANA" está repetida en "Candidatos".'],
        'Ninguna es de la pregunta 2' => [['candidatos' => ['Ana', 'ninguna']], 'candidatos', '"Ninguna" ya es una opción de la segunda pregunta: no la escriba como candidato.'],
        'candidato de la campaña fuera de la lista' => [['candidato_propio' => 'Carlos'], 'candidato_propio', 'El candidato de la campaña debe estar en la lista de candidatos.'],
        'sin nombre' => [['nombre' => '   '], 'nombre', 'El campo nombre es obligatorio.'],
    ]);

    it('una opción admite 60 caracteres y el nombre 80', function () {
        ingresarComo(adminConsultas())->post(route('consultas.store'), datosConsulta([
            'nombre' => str_repeat('n', 81),
            'problemas' => ['Empleo', str_repeat('p', 61)],
        ]))->assertSessionHasErrors(['nombre', 'problemas.1']);

        ingresarComo(adminConsultas())->post(route('consultas.store'), datosConsulta([
            'nombre' => str_repeat('n', 80),
            'problemas' => ['Empleo', str_repeat('p', 60)],
        ]))->assertSessionHasNoErrors();
    });

    it('el candidato de la campaña es opcional', function () {
        ingresarComo(adminConsultas())->post(route('consultas.store'), datosConsulta(['candidato_propio' => null]))
            ->assertSessionHasNoErrors();

        expect(Consulta::query()->sole()->candidato_propio)->toBeNull();
    });

    it('edita una consulta sin respuestas por completo y lo audita con el nombre nuevo', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Viejo']);

        editarConsulta($consulta, ['nombre' => 'Nuevo', 'candidatos' => ['Carla', 'Diego'], 'candidato_propio' => null])
            ->assertRedirect(route('consultas.show', $consulta))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Consulta guardada']);

        expect($consulta->refresh()->candidatos)->toBe(['Carla', 'Diego'])
            ->and(detallesDeAuditoria('consulta_editada'))->toBe(['Nuevo']);
    });

    it('con respuestas, aun anuladas, no se quitan ni renombran opciones', function (string $lista, array $nuevas) {
        $consulta = Consulta::factory()->create(['candidatos' => ['Ana', 'Beto'], 'problemas' => ['Empleo', 'Vías']]);
        ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $consulta->id]);

        editarConsulta($consulta, [$lista => $nuevas, 'candidato_propio' => null])
            ->assertSessionHasErrors([$lista => 'La consulta ya tiene respuestas: puede agregar opciones, pero no quitar ni renombrar las existentes.']);

        expect($consulta->refresh()->only(['candidatos', 'problemas']))->toBe(['candidatos' => ['Ana', 'Beto'], 'problemas' => ['Empleo', 'Vías']]);
    })->with([
        'quitar un candidato' => ['candidatos', ['Ana', 'Carla']],
        'renombrar un candidato' => ['candidatos', ['Ana', 'Beto Ruiz']],
        'cambiar mayúsculas' => ['candidatos', ['ana', 'Beto']],
        'quitar un problema' => ['problemas', ['Empleo', 'Salud']],
    ]);

    it('con respuestas sí agrega y reordena opciones, y cambia el candidato de la campaña', function () {
        $consulta = Consulta::factory()->create(['candidatos' => ['Ana', 'Beto'], 'problemas' => ['Empleo', 'Vías'], 'candidato_propio' => 'Ana']);
        ConsultaRespuesta::factory()->create(['consulta_id' => $consulta->id]);

        editarConsulta($consulta, [
            'nombre' => 'Sondeo',
            'candidatos' => ['Carla', 'Beto', 'Ana'],
            'problemas' => ['Vías', 'Empleo', 'Salud'],
            'candidato_propio' => 'Beto',
        ])->assertSessionHasNoErrors();

        expect($consulta->refresh()->only(['candidatos', 'problemas', 'candidato_propio']))->toBe([
            'candidatos' => ['Carla', 'Beto', 'Ana'],
            'problemas' => ['Vías', 'Empleo', 'Salud'],
            'candidato_propio' => 'Beto',
        ]);
    });

    it('la página de la consulta trae sus datos, si tiene respuestas y la pestaña pedida', function (?string $pedida, string $pestana) {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo', 'creada_en' => '2026-10-10 15:00:00+00']);

        ingresarComo(adminConsultas())->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => $pedida]))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Consultas/Show')
                ->where('pestana', $pestana)
                ->where('consulta.id', $consulta->id)
                ->where('consulta.nombre', 'Sondeo')
                ->where('consulta.estado', 'abierta')
                ->where('consulta.candidatos', ['Ana Gómez', 'Beto Ruiz', 'En blanco', 'No sabe / No responde'])
                ->where('consulta.candidato_propio', null)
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

    it('elimina una consulta sin respuestas con sus asignaciones y lo audita', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo']);
        ConsultaAsignacion::factory()->count(2)->create(['consulta_id' => $consulta->id]);

        ingresarComo(adminConsultas())->from(route('consultas.show', $consulta))
            ->delete(route('consultas.destroy', $consulta))
            ->assertRedirect(route('consultas.index'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Consulta eliminada']);

        expect(Consulta::query()->count())->toBe(0)
            ->and(ConsultaAsignacion::query()->count())->toBe(0)
            ->and(detallesDeAuditoria('consulta_eliminada'))->toBe(['Sondeo']);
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
