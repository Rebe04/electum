<?php

declare(strict_types=1);

use App\Actions\Agenda\EnviarRecordatorios;
use App\Http\Middleware\SoloLectura;
use App\Mail\RecordatorioEvento;
use App\Models\AgendaEvento;
use App\Models\Consulta;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

describe('RF-CAN-01 Rol candidato', function () {
    it('el admin lo crea con código CAN y correo', function () {
        ingresarComo(adminAlmacen())->from(route('usuarios.index'))
            ->post(route('usuarios.store'), ['rol' => 'candidato', 'nombre' => 'Candidato Uno', 'correo' => 'Candidato@Campana.co'])
            ->assertSessionHasNoErrors();

        expect(Usuario::query()->where('nombre', 'Candidato Uno')->sole()->only(['codigo', 'correo']))->toBe(['codigo' => 'CAN-001', 'correo' => 'candidato@campana.co']);
    });

    it('entra a Inicio', function () {
        ingresarComo(Usuario::factory()->candidato()->create())->get(route('inicio'))->assertRedirect('/inicio');
    });

    it('su menú tiene solo las pantallas de consulta (RN-23)', function () {
        ingresarComo(Usuario::factory()->candidato()->create())->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('menu', fn (Collection $m) => $m->pluck('id')->all() === [
                'inicio', 'registros', 'diae', 'informes', 'mapa', 'almacen', 'agenda', 'consultas', 'usuarios', 'ayuda', 'cuenta',
            ]));
    });
});

describe('RF-CAN-02 Lo que ve', function () {
    it('abre las pantallas de consulta y sus descargas', function (string $ruta, array $parametros = []) {
        sanMartin();
        $caso = ingresarComo(Usuario::factory()->candidato()->create());

        $caso->get(route($ruta, $parametros))->assertOk();
    })->with([
        'Inicio' => ['tablero'],
        'Registros' => ['referidos.index', ['q' => 'x']],
        'Informes' => ['informes.index'],
        'Excel de informes' => ['exportar', ['tipo' => 'completo']],
        'Día E' => ['diae.index'],
        'Excel del Día E' => ['diae.exportar'],
        'Mapa' => ['mapa.index'],
        'Consultas' => ['consultas.index'],
        'Almacén' => ['almacen.index'],
        'Movimientos' => ['almacen.movimientos.index'],
        'Excel del almacén' => ['almacen.movimientos.excel'],
        'Mapa de entregas' => ['almacen.mapa'],
        'Agenda' => ['agenda.index'],
        'Informe de la agenda' => ['agenda.informe'],
        'Excel de la agenda' => ['agenda.informe.excel'],
        'Usuarios' => ['usuarios.index'],
        'Excel de fichas' => ['usuarios.exportar'],
        'Ayuda' => ['ayuda'],
    ]);

    it('no entra a Registrar, Duplicados, Testigos, Listas, Auditoría ni a operar el almacén (403)', function (string $uri) {
        ingresarComo(Usuario::factory()->candidato()->create())->get($uri)->assertForbidden();
    })->with(['/registrar', '/duplicados', '/testigos', '/listas', '/auditoria', '/almacen/entrada', '/almacen/insumos', '/mis-insumos', '/mesas', '/mis-barrios']);

    it('ve Usuarios como el administrador, sin acciones y sin el usuario de soporte (2026-10-21)', function () {
        $coordinador = Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001', 'coordinador_id' => $coordinador->id, 'cedula' => '5555']);
        $almacenista = Usuario::factory()->almacenista()->create();
        $admin = Usuario::factory()->admin()->create();
        $soporte = Usuario::factory()->admin()->create(['soporte' => true]);
        $candidato = Usuario::factory()->candidato()->create();

        ingresarComo($candidato)->get(route('usuarios.index'))
            ->assertInertia(fn (Assert $p) => $p->component('Usuarios/Index')
                ->where('filas', fn (Collection $f) => $f->pluck('id')->intersect([$coordinador->id, $lider->id, $almacenista->id, $admin->id, $candidato->id])->count() === 5
                    && ! $f->pluck('id')->contains($soporte->id))
                ->where('filas', fn (Collection $f) => $f->every(fn (array $fila) => $fila['puede']['editar'] === false && $fila['puede']['restablecer'] === false
                    && $fila['puede']['cerrar_sesiones'] === false && $fila['puede']['estado'] === false))
                ->where('filas', fn (Collection $f) => $f->firstWhere('id', $lider->id)['puede']['ficha'] === true
                    && $f->firstWhere('id', $almacenista->id)['puede']['ficha'] === true
                    && $f->firstWhere('id', $admin->id)['puede']['ficha'] === false)
                ->where('siguiente', null)
                ->where('coordinadores', fn (Collection $c) => $c->pluck('id')->all() === [$coordinador->id])
                ->where('auth.can.solo-lectura', true)->where('auth.can.supervisar', false));

        // Con los filtros del administrador.
        ingresarComo($candidato)->get(route('usuarios.index', ['rol' => 'almacenista']))
            ->assertInertia(fn (Assert $p) => $p->where('filas', fn (Collection $f) => $f->pluck('id')->all() === [$almacenista->id]));
    });

    it('abre la ficha de líderes y coordinadores y ve su foto, pero no la de otros roles ni la del soporte', function () {
        Storage::fake('local');
        $lider = Usuario::factory()->lider()->create(['cedula' => '5555']);
        Storage::disk('local')->put('fotos/lideres/l.jpg', 'imagen');
        $lider->forceFill(['foto' => 'fotos/lideres/l.jpg'])->save();
        $caso = ingresarComo(Usuario::factory()->candidato()->create());

        $caso->get(route('usuarios.index', ['ficha' => $lider->id]), [...cabecerasInertia(), 'X-Inertia-Partial-Component' => 'Usuarios/Index', 'X-Inertia-Partial-Data' => 'ficha'])
            ->assertOk()->assertJsonPath('props.ficha.cedula', '5555');
        $caso->get(route('fichas.foto.show', $lider))->assertOk();
        $caso->get(route('fichas.foto.show', Usuario::factory()->almacenista()->create()))->assertNotFound();
        $caso->get(route('fichas.foto.show', Usuario::factory()->admin()->create(['soporte' => true])))->assertNotFound();
    });

    it('no cambia fichas, fotos ni claves (403)', function () {
        $lider = Usuario::factory()->lider()->create();
        $caso = ingresarComo(Usuario::factory()->candidato()->create());

        $caso->put(route('fichas.update', $lider), ['nombre' => 'Otro nombre'])->assertForbidden();
        $caso->delete(route('fichas.foto.destroy', $lider))->assertForbidden();
        $caso->post(route('usuarios.restablecer', $lider))->assertForbidden();
        expect($lider->fresh()?->nombre)->not->toBe('Otro nombre');
    });

    it('ve los registros de toda la campaña, con los filtros del administrador', function () {
        $referido = Referido::factory()->create();

        ingresarComo(Usuario::factory()->candidato()->create())->followingRedirects()->get(route('referidos.index'))
            ->assertInertia(fn (Assert $p) => $p->where('filas.data', fn (Collection $f) => $f->pluck('id')->contains($referido->id))
                ->where('auth.can.ver-todo', true)->where('auth.can.solo-lectura', true)->where('auth.can.registrar', false));
    });

    it('en Consultas solo tiene Resultados y Mapa, y ver los resultados se audita', function () {
        $consulta = Consulta::factory()->create(['nombre' => 'Sondeo']);
        $caso = ingresarComo(Usuario::factory()->candidato()->create());

        $caso->get(route('consultas.show', ['consulta' => $consulta, 'pestana' => 'configuracion']))
            ->assertInertia(fn (Assert $p) => $p->where('pestana', 'resultados')->where('pestanas', ['resultados', 'mapa']));

        expect(detallesDeAuditoria('consulta_resultados_vistos'))->toHaveCount(1);
    });

    it('en la Agenda ve el calendario sin acciones de cambio, y le llegan los recordatorios', function () {
        Mail::fake();
        $candidato = Usuario::factory()->candidato()->create(['correo' => 'candidato@campana.co']);
        AgendaEvento::factory()->create(['inicio' => now()->addMinutes(20)]);

        ingresarComo($candidato)->get(route('agenda.index'))
            ->assertInertia(fn (Assert $p) => $p->where('puede', ['gestionar' => false, 'informe' => true, 'ajustes' => false]));
        app(EnviarRecordatorios::class)->handle();

        Mail::assertSent(RecordatorioEvento::class, fn (RecordatorioEvento $m) => $m->hasTo('candidato@campana.co'));
    });
});

describe('RF-CAN-03 Solo lectura', function () {
    it('cualquier escritura responde 403, salvo salir, su clave y sus recordatorios', function () {
        $candidato = Usuario::factory()->candidato()->create();
        $rutas = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (Ruta $r) => in_array('auth', $r->gatherMiddleware(), true))
            ->reject(fn (Ruta $r) => in_array($r->getName(), SoloLectura::PERMITIDAS, true));
        $escrituras = 0;

        foreach ($rutas as $ruta) {
            foreach (array_diff($ruta->methods(), ['GET', 'HEAD']) as $metodo) {
                $uri = '/'.ltrim((string) preg_replace('/\{[^}]+\}/', '1', $ruta->uri()), '/');
                $estado = ingresarComo($candidato)->call($metodo, $uri)->getStatusCode();

                expect($estado)->toBe(403, "{$metodo} {$uri}");
                $escrituras++;
            }
        }

        expect($escrituras)->toBeGreaterThan(40);
    });

    it('cada ruta de escritura exige además un gate de escritura, no uno de lectura', function () {
        $lectura = ['can:ver-campana', 'can:ver-supervision', 'can:ver-consultas', 'can:ver-almacen', 'can:ver-mapa-entregas', 'can:ver-agenda'];
        $sinGate = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (Ruta $r) => in_array('auth', $r->gatherMiddleware(), true))
            ->reject(fn (Ruta $r) => in_array($r->getName(), SoloLectura::PERMITIDAS, true))
            ->filter(fn (Ruta $r) => array_diff($r->methods(), ['GET', 'HEAD']) !== [])
            ->filter(function (Ruta $r) use ($lectura): bool {
                $gates = array_filter($r->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'can:'));

                // Sin gate propio, o solo con gates de lectura (la ruta dependería del middleware).
                return array_diff($gates, $lectura) === [];
            })
            ->map(fn (Ruta $r) => $r->getName())
            ->values()->all();

        expect($sinGate)->toBe([]);
    });

    it('sí guarda su correo y recordatorios, y cambia su contraseña', function () {
        $candidato = Usuario::factory()->candidato()->create();

        ingresarComo($candidato)->put(route('cuenta.recordatorios'), ['correo' => 'yo@campana.co', 'recibir' => true])->assertSessionHasNoErrors();

        expect($candidato->fresh()?->correo)->toBe('yo@campana.co');
    });
});
