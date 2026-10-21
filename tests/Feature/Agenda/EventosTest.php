<?php

declare(strict_types=1);

use App\Enums\EstadoEvento;
use App\Models\AgendaEvento;
use App\Models\Referido;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\travelTo;

/** Hora de Colombia, en UTC como se guarda (doc 03: todo en UTC). */
function bogota(int $a, int $m, int $d, int $h, int $min, int $s = 0): CarbonImmutable
{
    return CarbonImmutable::create($a, $m, $d, $h, $min, $s, 'America/Bogota')->utc();
}

beforeEach(function () {
    // Martes 2026-10-20, 10:00 hora de Colombia.
    travelTo(bogota(2026, 10, 20, 10, 0, 0));
});

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function eventoNuevo(array $cambios = []): array
{
    return [
        'titulo' => 'Reunión con la JAC El Prado', 'tipo' => 'reunion', 'fecha' => '2026-10-22', 'hora_inicio' => '18:00',
        'hora_fin' => '19:30', 'lugar' => 'Salón comunal El Prado', 'prioridad' => 'normal', 'recordatorio_minutos' => 30,
        ...$cambios,
    ];
}

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function programar(array $datos, ?Usuario $como = null): TestResponse
{
    return ingresarComo($como ?? Usuario::factory()->coordinadorAgenda()->create())->from(route('agenda.index'))->post(route('agenda.eventos.store'), $datos);
}

describe('RF-AGE-01 Rol coordinador de agenda', function () {
    it('el admin lo crea con código AG y correo en minúsculas', function () {
        ingresarComo(adminAlmacen())->from(route('usuarios.index'))
            ->post(route('usuarios.store'), ['rol' => 'coordinador_agenda', 'nombre' => 'Agenda Central', 'correo' => ' Agenda@Campana.CO ', ...fichaNueva()])
            ->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Agenda Central')->sole()->only(['codigo', 'correo']))->toBe(['codigo' => 'AG-001', 'correo' => 'agenda@campana.co']);
    });

    it('entra a la Agenda y solo ve Agenda, Ayuda y Mi cuenta (RN-22)', function () {
        $agenda = Usuario::factory()->coordinadorAgenda()->create();

        ingresarComo($agenda)->get(route('inicio'))->assertRedirect('/agenda');
        ingresarComo($agenda)->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p->where('menu', fn (Collection $m) => $m->pluck('id')->all() === ['agenda', 'ayuda', 'cuenta']));
        ingresarComo($agenda)->get(route('referidos.index'))->assertForbidden();
        ingresarComo($agenda)->get(route('almacen.index'))->assertForbidden();
    });

    it('a los demás roles no se les guarda correo', function () {
        ingresarComo(adminAlmacen())->post(route('usuarios.store'), ['rol' => 'encuestador', 'nombre' => 'Eva Sáenz', 'correo' => 'eva@x.co', ...fichaNueva()])->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Eva Sáenz')->value('correo'))->toBeNull();
    });

    it('valida el formato del correo', function () {
        ingresarComo(adminAlmacen())->post(route('usuarios.store'), ['rol' => 'coordinador_agenda', 'nombre' => 'Agenda Central', 'correo' => 'no-es-correo'])
            ->assertSessionHasErrors('correo');
    });

    it('quien tiene registros no pasa a coordinador de agenda, salvo con el soporte', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->create(['lider_id' => $lider->id]);

        editarRolDe(adminAlmacen(), $lider, ['rol' => 'coordinador_agenda'])
            ->assertSessionHasErrors(['rol' => 'Este usuario tiene registros a su nombre; no puede ser coordinador de agenda.']);
        editarRolDe(Usuario::factory()->soporte()->create(), $lider, ['rol' => 'coordinador_agenda'])->assertSessionHasNoErrors();
    });

    it('coordinadores, líderes y el almacenista no ven la agenda (403)', function (string $rol) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('agenda.index'))->assertForbidden();
        programar(eventoNuevo(), Usuario::factory()->{$rol}()->create())->assertForbidden();
    })->with(['coordinador', 'lider', 'almacenista', 'encuestador']);
});

describe('RF-AGE-02 Calendario', function () {
    it('muestra la semana de lunes a domingo en hora local, con el enlace de WhatsApp del responsable', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-010', 'nombre' => 'Luis Rojas', 'telefono' => '3001234567']);
        $evento = AgendaEvento::factory()->create([
            'titulo' => 'Reunión JAC', 'inicio' => bogota(2026, 10, 22, 18, 0, 0),
            'lugar' => 'Salón comunal', 'responsable_id' => $lider->id,
        ]);
        // Domingo 25 a las 23:30 en Colombia es lunes 26 en UTC: sigue en esta semana.
        AgendaEvento::factory()->create(['titulo' => 'Cierre domingo', 'inicio' => bogota(2026, 10, 25, 23, 30, 0)]);
        AgendaEvento::factory()->create(['titulo' => 'Otra semana', 'inicio' => bogota(2026, 10, 27, 9, 0, 0)]);

        ingresarComo(Usuario::factory()->coordinadorAgenda()->create())->get(route('agenda.index'))
            ->assertInertia(fn (Assert $p) => $p->component('Agenda/Index')
                ->where('lunes', '2026-10-19')
                ->where('eventos', fn (Collection $e) => $e->pluck('titulo')->all() === ['Reunión JAC', 'Cierre domingo'])
                ->where('eventos.0.fecha', '2026-10-22')
                ->where('eventos.0.hora_inicio', '18:00')
                ->where('eventos.0.responsable', ['id' => $lider->id, 'codigo' => 'L-010', 'nombre' => 'Luis Rojas', 'telefono' => '3001234567'])
                ->where('eventos.0.whatsapp', 'https://wa.me/573001234567?text='.rawurlencode('Hola Luis Rojas, le recordamos: Reunión JAC, jueves 22 de octubre a las 6:00 pm, en Salón comunal.'))
                ->where('puede', ['gestionar' => true, 'informe' => false, 'ajustes' => false])
                ->where('recordatorios', null));

        ingresarComo(Usuario::factory()->coordinadorAgenda()->create())->get(route('agenda.index', ['semana' => '2026-10-28']))
            ->assertInertia(fn (Assert $p) => $p->where('lunes', '2026-10-26')->has('eventos', 1));
        expect($evento->id)->toBeInt();
    });

    it('el mes trae las semanas completas que lo cubren, en hora local (2026-10-21)', function () {
        // Octubre de 2026 empieza en jueves y termina en sábado: de lunes 28-sep a domingo 1-nov.
        AgendaEvento::factory()->create(['titulo' => 'Antes', 'inicio' => bogota(2026, 9, 27, 20, 0, 0)]);
        AgendaEvento::factory()->create(['titulo' => 'Lunes de la primera semana', 'inicio' => bogota(2026, 9, 28, 8, 0, 0)]);
        AgendaEvento::factory()->create(['titulo' => 'Mitad de mes', 'inicio' => bogota(2026, 10, 15, 9, 0, 0)]);
        AgendaEvento::factory()->cancelado()->create(['titulo' => 'Cancelado', 'inicio' => bogota(2026, 10, 15, 11, 0, 0)]);
        // Domingo 1-nov 23:30 en Colombia es lunes 2-nov en UTC: sigue en la cuadrícula.
        AgendaEvento::factory()->create(['titulo' => 'Último domingo', 'inicio' => bogota(2026, 11, 1, 23, 30, 0)]);
        AgendaEvento::factory()->create(['titulo' => 'Después', 'inicio' => bogota(2026, 11, 2, 8, 0, 0)]);
        $caso = ingresarComo(Usuario::factory()->coordinadorAgenda()->create());

        $caso->get(route('agenda.index', ['vista' => 'mes', 'mes' => '2026-10']))
            ->assertInertia(fn (Assert $p) => $p->where('vista', 'mes')
                ->where('calendario.mes', '2026-10')
                ->where('calendario.desde', '2026-09-28')
                ->where('calendario.hasta', '2026-11-01')
                ->where('calendario.eventos', fn (Collection $e) => $e->pluck('titulo')->all() === ['Lunes de la primera semana', 'Mitad de mes', 'Cancelado', 'Último domingo'])
                ->where('calendario.eventos.3.fecha', '2026-11-01'));
    });

    it('sin mes es el del día pedido o el de hoy; un mes o una vista inválidos no fallan', function () {
        $caso = ingresarComo(Usuario::factory()->coordinadorAgenda()->create());

        $caso->get(route('agenda.index'))
            ->assertInertia(fn (Assert $p) => $p->where('vista', 'semana')->where('calendario.mes', '2026-10'));
        $caso->get(route('agenda.index', ['semana' => '2026-12-03']))
            ->assertInertia(fn (Assert $p) => $p->where('lunes', '2026-11-30')->where('calendario.mes', '2026-12')
                ->where('calendario.desde', '2026-11-30')->where('calendario.hasta', '2027-01-03'));
        $caso->get(route('agenda.index', ['vista' => 'año', 'mes' => '2026-13', 'semana' => '2026-11-04']))
            ->assertInertia(fn (Assert $p) => $p->where('vista', 'semana')->where('calendario.mes', '2026-11'));
        $caso->get(route('agenda.index', ['mes' => '0000-01']))->assertInertia(fn (Assert $p) => $p->where('calendario.mes', '2026-10'));
    });
});

describe('RF-AGE-03 Crear y editar', function () {
    it('programa el evento en hora local y lo audita', function () {
        $lider = Usuario::factory()->lider()->create();

        programar(eventoNuevo(['responsable_id' => $lider->id, 'solicitante_nombre' => 'Ana JAC', 'solicitante_telefono' => '+57 300 111 2233', 'asistentes_estimados' => 40]))
            ->assertRedirect(route('agenda.index', ['semana' => '2026-10-22']))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Evento creado']);

        $evento = AgendaEvento::query()->sole();
        expect($evento->inicio->toIso8601String())->toBe('2026-10-22T23:00:00+00:00')
            ->and($evento->fin?->toIso8601String())->toBe('2026-10-23T00:30:00+00:00')
            ->and($evento->only(['responsable_id', 'solicitante_telefono', 'asistentes_estimados', 'recordatorio_minutos']))
            ->toBe(['responsable_id' => $lider->id, 'solicitante_telefono' => '3001112233', 'asistentes_estimados' => 40, 'recordatorio_minutos' => 30])
            ->and($evento->estado)->toBe(EstadoEvento::Programada)
            ->and(detallesDeAuditoria('agenda_creado'))->toBe(['Reunión con la JAC El Prado (2026-10-22 18:00)']);
    });

    it('valida los campos, el fin el mismo día y que no empiece en el pasado', function () {
        programar(eventoNuevo(['titulo' => 'R', 'tipo' => 'fiesta', 'lugar' => '', 'recordatorio_minutos' => 45, 'prioridad' => 'urgente']))
            ->assertSessionHasErrors(['titulo', 'tipo', 'lugar', 'recordatorio_minutos', 'prioridad']);
        programar(eventoNuevo(['hora_fin' => '17:00']))->assertSessionHasErrors(['hora_fin' => 'El fin debe ser después del inicio y el mismo día.']);
        programar(eventoNuevo(['fecha' => '2026-10-20', 'hora_inicio' => '09:00', 'hora_fin' => null]))
            ->assertSessionHasErrors(['hora_inicio' => 'El evento no puede empezar en el pasado.']);

        expect(AgendaEvento::query()->exists())->toBeFalse();
    });

    it('el responsable debe ser un líder o coordinador activo', function () {
        programar(eventoNuevo(['responsable_id' => Usuario::factory()->almacenista()->create()->id]))
            ->assertSessionHasErrors(['responsable_id' => 'El responsable debe ser un líder o coordinador activo.']);
        programar(eventoNuevo(['responsable_id' => Usuario::factory()->lider()->inactivo()->create()->id]))->assertSessionHasErrors('responsable_id');
    });

    it('avisa el cruce de horario y guarda si se confirma', function () {
        AgendaEvento::factory()->create(['titulo' => 'Entrevista radio', 'inicio' => bogota(2026, 10, 22, 17, 30, 0)]);
        AgendaEvento::factory()->cancelado()->create(['inicio' => bogota(2026, 10, 22, 18, 0, 0)]);

        programar(eventoNuevo())->assertSessionHasErrors(['confirmar_cruce' => 'Se cruza con "Entrevista radio" (17:30–18:30). ¿Guardar de todos modos?']);
        programar(eventoNuevo(['confirmar_cruce' => true]))->assertSessionHasNoErrors();
        programar(eventoNuevo(['hora_inicio' => '19:30', 'hora_fin' => null, 'titulo' => 'Justo después']))->assertSessionHasNoErrors();

        expect(AgendaEvento::query()->count())->toBe(4);
    });

    it('editar cambia los datos pero no la fecha, y no se edita un evento realizado o cancelado', function () {
        $evento = AgendaEvento::factory()->create(['titulo' => 'Reunión', 'inicio' => bogota(2026, 10, 22, 18, 0, 0)]);
        $caso = ingresarComo(Usuario::factory()->coordinadorAgenda()->create());

        $caso->from(route('agenda.index'))->put(route('agenda.eventos.update', $evento), eventoNuevo(['titulo' => 'Reunión ampliada', 'fecha' => '2026-12-01', 'hora_inicio' => '07:00']))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Evento actualizado']);

        expect($evento->fresh()?->titulo)->toBe('Reunión ampliada')
            ->and($evento->fresh()?->inicio->toIso8601String())->toBe('2026-10-22T23:00:00+00:00')
            ->and(detallesDeAuditoria('agenda_editado'))->toBe(['Reunión ampliada']);

        $cancelado = AgendaEvento::factory()->cancelado()->create();
        $caso->put(route('agenda.eventos.update', $cancelado), eventoNuevo())->assertSessionHasErrors(['estado' => 'Este evento ya fue cancelada: no se puede cambiar.']);
    });
});

describe('RF-AGE-04 Reprogramar', function () {
    it('mueve la fecha, cuenta la reprogramación, rehabilita el recordatorio y lo audita', function () {
        $evento = AgendaEvento::factory()->create(['titulo' => 'Reunión', 'inicio' => bogota(2026, 10, 22, 18, 0, 0)]);
        $evento->forceFill(['recordatorio_enviado_en' => now()])->save();
        $caso = ingresarComo(Usuario::factory()->coordinadorAgenda()->create());

        $caso->post(route('agenda.eventos.reprogramar', $evento), ['fecha' => '2026-10-24', 'hora_inicio' => '10:00', 'hora_fin' => ''])
            ->assertRedirect(route('agenda.index', ['semana' => '2026-10-24']))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Evento reprogramado']);
        $caso->post(route('agenda.eventos.reprogramar', $evento), ['fecha' => '2026-10-25', 'hora_inicio' => '10:00']);

        $evento->refresh();
        expect($evento->estado)->toBe(EstadoEvento::Reprogramada)
            ->and($evento->reprogramaciones)->toBe(2)
            ->and($evento->recordatorio_enviado_en)->toBeNull()
            ->and(detallesDeAuditoria('agenda_reprogramado'))->toBe(['Reunión: 2026-10-22 18:00 → 2026-10-24 10:00', 'Reunión: 2026-10-24 10:00 → 2026-10-25 10:00']);
    });

    it('no reprograma al pasado ni un evento cancelado; el cruce no cuenta consigo mismo', function () {
        $evento = AgendaEvento::factory()->create(['inicio' => bogota(2026, 10, 22, 18, 0, 0)]);
        $caso = ingresarComo(Usuario::factory()->coordinadorAgenda()->create());

        $caso->post(route('agenda.eventos.reprogramar', $evento), ['fecha' => '2026-10-19', 'hora_inicio' => '10:00'])
            ->assertSessionHasErrors(['hora_inicio' => 'El evento no puede empezar en el pasado.']);
        $caso->post(route('agenda.eventos.reprogramar', $evento), ['fecha' => '2026-10-22', 'hora_inicio' => '18:15'])->assertSessionHasNoErrors();
        $cancelado = AgendaEvento::factory()->cancelado()->create();
        $caso->post(route('agenda.eventos.reprogramar', $cancelado), ['fecha' => '2026-10-30', 'hora_inicio' => '10:00'])->assertSessionHasErrors('estado');
    });
});

describe('RF-AGE-05 Cerrar y cancelar', function () {
    it('marca realizado con los asistentes solo cuando ya empezó', function () {
        $futuro = AgendaEvento::factory()->create(['inicio' => bogota(2026, 10, 22, 18, 0, 0)]);
        $pasado = AgendaEvento::factory()->create(['titulo' => 'Recorrido', 'inicio' => bogota(2026, 10, 20, 8, 0, 0)]);
        $caso = ingresarComo(Usuario::factory()->coordinadorAgenda()->create());

        $caso->post(route('agenda.eventos.realizado', $futuro), ['asistentes_reales' => 30])->assertSessionHasErrors(['asistentes_reales' => 'El evento aún no ha empezado.']);
        $caso->post(route('agenda.eventos.realizado', $pasado), ['asistentes_reales' => -1])->assertSessionHasErrors('asistentes_reales');
        $caso->post(route('agenda.eventos.realizado', $pasado), ['asistentes_reales' => 35])->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Evento cerrado']);
        $caso->post(route('agenda.eventos.realizado', $pasado), ['asistentes_reales' => 40])->assertSessionHasErrors('estado');

        expect($pasado->fresh()?->only(['asistentes_reales']))->toBe(['asistentes_reales' => 35])
            ->and($pasado->fresh()?->estado)->toBe(EstadoEvento::Realizada)
            ->and(detallesDeAuditoria('agenda_realizado'))->toBe(['Recorrido: 35 asistentes']);
    });

    it('cancela con motivo y queda final', function () {
        $evento = AgendaEvento::factory()->create(['titulo' => 'Foro']);
        $caso = ingresarComo(Usuario::factory()->coordinadorAgenda()->create());

        $caso->post(route('agenda.eventos.cancelar', $evento), ['motivo' => 'no'])->assertSessionHasErrors('motivo');
        $caso->post(route('agenda.eventos.cancelar', $evento), ['motivo' => 'Lluvia fuerte'])->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Evento cancelado']);
        $caso->post(route('agenda.eventos.cancelar', $evento), ['motivo' => 'Otra vez'])->assertSessionHasErrors('estado');

        expect($evento->fresh()?->estado)->toBe(EstadoEvento::Cancelada)
            ->and(detallesDeAuditoria('agenda_cancelado'))->toBe(['Foro: Lluvia fuerte']);
    });
});

describe('RF-AGE-08 Ajustes y RF-CTA-02 Mi cuenta', function () {
    it('el admin apaga y prende los recordatorios de la campaña; el coordinador de agenda no puede', function () {
        $admin = adminAlmacen();

        ingresarComo($admin)->get(route('agenda.index'))->assertInertia(fn (Assert $p) => $p->where('recordatorios', true)->where('puede.ajustes', true));
        ingresarComo($admin)->put(route('agenda.ajustes'), ['recordatorios' => false])->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Ajustes guardados']);
        ingresarComo($admin)->get(route('agenda.index'))->assertInertia(fn (Assert $p) => $p->where('recordatorios', false));
        ingresarComo(Usuario::factory()->coordinadorAgenda()->create())->put(route('agenda.ajustes'), ['recordatorios' => true])->assertForbidden();

        expect(detallesDeAuditoria('agenda_ajustes'))->toBe(['recordatorios: desactivados']);
    });

    it('el coordinador de agenda guarda su correo y se sale de los recordatorios en Mi cuenta', function () {
        $agenda = Usuario::factory()->coordinadorAgenda()->create();

        ingresarComo($agenda)->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p->where('recordatorios', ['correo' => null, 'recibir' => true]));
        ingresarComo($agenda)->from(route('cuenta'))->put(route('cuenta.recordatorios'), ['correo' => 'MIA@Campana.co', 'recibir' => false])
            ->assertRedirect(route('cuenta'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Datos guardados']);

        expect($agenda->fresh()?->only(['correo', 'recibir_recordatorios']))->toBe(['correo' => 'mia@campana.co', 'recibir_recordatorios' => false]);
    });

    it('los demás roles no tienen esa tarjeta ni pueden guardarla', function (string $rol) {
        $usuario = Usuario::factory()->{$rol}()->create();

        ingresarComo($usuario)->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p->where('recordatorios', null));
        ingresarComo($usuario)->put(route('cuenta.recordatorios'), ['correo' => 'x@y.co', 'recibir' => true])->assertForbidden();
    })->with(['admin', 'lider', 'almacenista']);
});
