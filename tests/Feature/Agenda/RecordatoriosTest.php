<?php

declare(strict_types=1);

use App\Actions\Agenda\EnviarRecordatorios;
use App\Mail\RecordatorioEvento;
use App\Models\AgendaEvento;
use App\Models\Ajuste;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\travelTo;

/** Hora de Colombia, en UTC. */
function horaBogota(int $d, int $h, int $min = 0): CarbonImmutable
{
    return CarbonImmutable::create(2026, 10, $d, $h, $min, 0, 'America/Bogota')->utc();
}

beforeEach(function () {
    Mail::fake();
    travelTo(horaBogota(22, 17, 25));
});

describe('RF-AGE-07 Recordatorios por correo', function () {
    it('avisa a los coordinadores de agenda activos con correo que no se salieron, una sola vez', function () {
        Usuario::factory()->coordinadorAgenda()->create(['correo' => 'agenda@campana.co']);
        Usuario::factory()->coordinadorAgenda()->create(['correo' => 'salida@campana.co', 'recibir_recordatorios' => false]);
        Usuario::factory()->coordinadorAgenda()->create(['correo' => null]);
        Usuario::factory()->coordinadorAgenda()->inactivo()->create(['correo' => 'inactivo@campana.co']);
        Usuario::factory()->admin()->create(['correo' => 'admin@campana.co']);
        $evento = AgendaEvento::factory()->create(['titulo' => 'Reunión JAC', 'inicio' => horaBogota(22, 18), 'recordatorio_minutos' => 60]);

        expect(app(EnviarRecordatorios::class)->handle())->toBe(1)
            ->and(app(EnviarRecordatorios::class)->handle())->toBe(0);

        Mail::assertSent(RecordatorioEvento::class, 1);
        Mail::assertSent(RecordatorioEvento::class, fn (RecordatorioEvento $m) => $m->hasTo('agenda@campana.co') && $m->evento->is($evento));
        expect($evento->fresh()?->recordatorio_enviado_en)->not->toBeNull()
            ->and(detallesDeAuditoria('agenda_recordatorio'))->toBe(['Reunión JAC: 1 correo(s)']);
    });

    it('respeta el tiempo elegido en cada evento y no avisa lo que ya empezó', function () {
        Usuario::factory()->coordinadorAgenda()->create(['correo' => 'agenda@campana.co']);
        $a30 = AgendaEvento::factory()->create(['titulo' => 'En 35 min con aviso de 30', 'inicio' => horaBogota(22, 18, 0), 'recordatorio_minutos' => 30]);
        $a60 = AgendaEvento::factory()->create(['titulo' => 'En 35 min con aviso de 60', 'inicio' => horaBogota(22, 18, 0), 'recordatorio_minutos' => 60]);
        AgendaEvento::factory()->create(['titulo' => 'Sin recordatorio', 'inicio' => horaBogota(22, 17, 40), 'recordatorio_minutos' => 0]);
        AgendaEvento::factory()->create(['titulo' => 'Ya empezó', 'inicio' => horaBogota(22, 17, 0), 'recordatorio_minutos' => 60]);
        AgendaEvento::factory()->cancelado()->create(['titulo' => 'Cancelado', 'inicio' => horaBogota(22, 17, 45)]);

        app(EnviarRecordatorios::class)->handle();
        Mail::assertSent(RecordatorioEvento::class, fn (RecordatorioEvento $m) => $m->evento->is($a60));
        Mail::assertSent(RecordatorioEvento::class, 1);

        travelTo(horaBogota(22, 17, 30));
        app(EnviarRecordatorios::class)->handle();
        Mail::assertSent(RecordatorioEvento::class, fn (RecordatorioEvento $m) => $m->evento->is($a30));
        Mail::assertSent(RecordatorioEvento::class, 2);
    });

    it('al reprogramar se avisa otra vez con la hora nueva', function () {
        Usuario::factory()->coordinadorAgenda()->create(['correo' => 'agenda@campana.co']);
        $agenda = Usuario::factory()->coordinadorAgenda()->create();
        $evento = AgendaEvento::factory()->create(['inicio' => horaBogota(22, 17, 50), 'recordatorio_minutos' => 30]);
        app(EnviarRecordatorios::class)->handle();

        ingresarComo($agenda)->post(route('agenda.eventos.reprogramar', $evento), ['fecha' => '2026-10-22', 'hora_inicio' => '17:45'])->assertSessionHasNoErrors();
        app(EnviarRecordatorios::class)->handle();

        Mail::assertSent(RecordatorioEvento::class, 2);
    });

    it('con el interruptor de la campaña apagado no envía nada', function () {
        Usuario::factory()->coordinadorAgenda()->create(['correo' => 'agenda@campana.co']);
        $evento = AgendaEvento::factory()->create(['inicio' => horaBogota(22, 17, 50)]);
        Ajuste::guardar(Ajuste::RECORDATORIOS_AGENDA, false);

        app(EnviarRecordatorios::class)->handle();

        Mail::assertNothingSent();
        expect($evento->fresh()?->recordatorio_enviado_en)->toBeNull();
    });

    it('sin destinatarios marca el evento como avisado sin auditar', function () {
        $evento = AgendaEvento::factory()->create(['inicio' => horaBogota(22, 17, 50)]);

        expect(app(EnviarRecordatorios::class)->handle())->toBe(1);
        Mail::assertNothingSent();
        expect($evento->fresh()?->recordatorio_enviado_en)->not->toBeNull()
            ->and(detallesDeAuditoria('agenda_recordatorio'))->toBe([]);
    });

    it('el correo trae el evento, el responsable y el botón de WhatsApp', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-010', 'nombre' => 'Luis Rojas', 'telefono' => '3001234567']);
        $evento = AgendaEvento::factory()->create([
            'titulo' => 'Reunión JAC', 'inicio' => horaBogota(22, 18), 'fin' => horaBogota(22, 19, 30), 'lugar' => 'Salón comunal',
            'responsable_id' => $lider->id, 'solicitante_nombre' => 'Ana JAC', 'objetivo' => 'Presentar la propuesta', 'recordatorio_minutos' => 30,
        ]);
        $correo = new RecordatorioEvento($evento->load('responsable'));

        $correo->assertHasSubject('Recordatorio: Reunión JAC a las 6:00 pm');
        $correo->assertSeeInOrderInHtml(['Recordatorio de la agenda', 'Reunión JAC', 'Reunión', 'Jueves 22 de octubre', '6:00 pm – 7:30 pm', 'Empieza en 30 minutos']);
        $correo->assertSeeInHtml('Salón comunal');
        $correo->assertSeeInHtml('Presentar la propuesta');
        $correo->assertSeeInHtml('L-010 · Luis Rojas · Tel. 3001234567');
        $correo->assertSeeInHtml('Ana JAC');
        $correo->assertSeeInHtml('Avise al responsable antes de que empiece.');
        $correo->assertSeeInHtml('https://wa.me/573001234567?text=', false);
        $correo->assertSeeInHtml('Avisar por WhatsApp');
        // Versión en texto, sin etiquetas.
        $correo->assertSeeInText('Reunión JAC');
        $correo->assertSeeInText('jueves 22 de octubre a las 6:00 pm');
        $correo->assertDontSeeInText('<table');
    });

    it('lleva la línea gráfica de Electum: logo, nombre de la campaña y pie de la marca', function () {
        config(['app.name' => 'Campaña Prueba']);
        $evento = AgendaEvento::factory()->create(['inicio' => horaBogota(22, 18), 'prioridad' => 'alta']);
        $correo = new RecordatorioEvento($evento);

        $correo->assertSeeInHtml(asset('correo/electum.png'), false);
        $correo->assertSeeInHtml('alt="ELECTUM DATA"', false);
        $correo->assertSeeInHtml('Campaña Prueba');
        $correo->assertSeeInHtml('inteligencia electoral basada en datos');
        $correo->assertSeeInHtml('Prioridad alta');
        $correo->assertSeeInHtml('#0a0f2c', false);
        expect(public_path('correo/electum.png'))->toBeFile();
    });

    it('sin responsable lo dice y no trae el botón de WhatsApp', function () {
        $correo = new RecordatorioEvento(AgendaEvento::factory()->create(['inicio' => horaBogota(22, 18), 'responsable_id' => null]));

        $correo->assertSeeInHtml('Sin responsable asignado.');
        $correo->assertDontSeeInHtml('Avisar por WhatsApp');
    });

    it('lo que escriben las personas no se vuelve enlace, formato ni HTML en el correo', function () {
        $evento = AgendaEvento::factory()->create(['titulo' => 'Clic [aquí](https://malo.example) *ya* <b>x</b>', 'lugar' => 'Salón #3', 'inicio' => horaBogota(22, 18)]);
        $correo = new RecordatorioEvento($evento);

        $correo->assertDontSeeInHtml('href="https://malo.example"', false);
        $correo->assertDontSeeInHtml('<b>x</b>', false);
        $correo->assertSeeInHtml('Clic [aquí](https://malo.example) *ya* &lt;b&gt;x&lt;/b&gt;', false);
        $correo->assertSeeInHtml('Salón #3', false);
    });

    it('el comando corre cada minuto en el programador', function () {
        expect(Artisan::call('agenda:recordatorios'))->toBe(0);

        $eventos = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'agenda:recordatorios'));
        expect($eventos)->toHaveCount(1)->and($eventos->first()?->expression)->toBe('* * * * *');
    });
});
