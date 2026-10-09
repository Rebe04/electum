<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Auditoria;
use App\Models\Usuario;
use App\Services\Sesiones;
use Database\Factories\UsuarioFactory;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Console\Scheduling\Event as TareaProgramada;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\Cliente;
use Tests\Support\Entorno;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;

function clienteConSesion(Usuario $u): Cliente
{
    $c = new Cliente;
    $c->inertia('GET', '/login');
    $c->inertia('POST', '/login', ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])->assertRedirect('/');

    return $c;
}

it('salir borra la sesión, audita y vuelve al login', function () {
    $u = Usuario::factory()->create();
    $c = clienteConSesion($u);
    $id = $c->idSesion();

    $c->inertia('POST', '/logout')->assertRedirect('/login');

    expect(DB::table('sessions')->where('id', $id)->exists())->toBeFalse()
        ->and(Auditoria::query()->where('accion', 'cierre_sesion')->value('usuario_id'))->toBe($u->id);
    $c->json('GET', '/')->assertUnauthorized();
});

it('vence tras 8 horas sin actividad', function () {
    $c = clienteConSesion(Usuario::factory()->create());

    travel(7 * 60 + 59)->minutes();
    $c->json('GET', '/')->assertOk();

    travel(8 * 60 + 1)->minutes();
    $c->json('GET', '/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
});

it('vence a los 3 días desde el ingreso aunque haya actividad', function () {
    $c = clienteConSesion(Usuario::factory()->create());

    foreach (range(1, 10) as $_) {           // 70 horas
        travel(7)->hours();
        $c->json('GET', '/')->assertOk();
    }

    travel(7)->hours();                       // 77 horas > 72
    $c->json('GET', '/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
});

it('al vencer con la app abierta avisa en el login', function () {
    freezeTime();
    $u = Usuario::factory()->create();
    $version = app(HandleInertiaRequests::class)->version(Request::create('/'));

    actingAs($u)->withSession(['login_en' => now()->subDays(3)->subSecond()->getTimestamp()])
        ->withHeader('X-Inertia', 'true')
        ->withHeader('X-Inertia-Version', (string) $version)
        ->get('/')
        ->assertRedirect('/login')
        ->assertSessionHas('mensaje', 'Su sesión terminó. Ingrese de nuevo.');
});

it('a los 3 días exactos la sesión sigue válida', function () {
    freezeTime();
    $u = Usuario::factory()->create();

    actingAs($u)->withSession(['login_en' => now()->subDays(3)->getTimestamp()])
        ->getJson('/')->assertOk();
});

it('un envío Inertia con la sesión vencida vuelve al login con el mensaje', function () {
    $c = clienteConSesion(Usuario::factory()->create());
    travel(9)->hours();

    $c->inertia('POST', '/logout')->assertRedirect('/login');
    expect($c->inertia('GET', '/login')->json('props.mensaje'))->toBe('Su sesión terminó. Ingrese de nuevo.');
});

it('cerrarDe borra las sesiones del usuario salvo la indicada', function () {
    [$u, $otro] = Usuario::factory()->count(2)->create()->all();
    $fila = fn (string $id, int $usuario) => ['id' => $id, 'user_id' => $usuario, 'payload' => '', 'last_activity' => now()->getTimestamp()];
    DB::table('sessions')->insert([$fila('a', $u->id), $fila('b', $u->id), $fila('c', $otro->id)]);

    expect(Sesiones::cerrarDe($u, 'a'))->toBe(1)
        ->and(DB::table('sessions')->orderBy('id')->pluck('id')->all())->toBe(['a', 'c'])
        ->and(Sesiones::cerrarDe($u))->toBe(1)
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['c']);
});

it('limpia cada hora las sesiones vencidas', function () {
    $fila = fn (string $id, int $hace) => ['id' => $id, 'payload' => '', 'last_activity' => now()->subMinutes($hace)->getTimestamp()];
    DB::table('sessions')->insert([$fila('vieja', 481), $fila('viva', 479)]);

    expect(Sesiones::limpiarVencidas())->toBe(1)
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['viva'])
        ->and(collect(app(Schedule::class)->events())->first(fn (TareaProgramada $e) => $e->description === 'limpiar-sesiones')?->expression)->toBe('0 * * * *');
});

it('no borra sesiones vencidas a mitad de una petición (sin lotería de Laravel)', function () {
    // Con la lotería, la petición que encuentra su sesión vencida podía borrarla antes de guardar
    // el aviso y clearHistory: el login quedaba sin "Su sesión terminó." (2 % de las veces).
    // La limpieza la hace el scheduler (limpiar-sesiones, cada hora).
    expect(config('session.lottery'))->toBe([0, 100]);
});

it('cerrarDe expulsa al navegador con sesión real', function () {
    $u = Usuario::factory()->create();
    $c = clienteConSesion($u);
    $c->json('GET', '/')->assertOk();

    Sesiones::cerrarDe($u);

    $c->json('GET', '/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
});

it('cerrarDe conserva la sesión indicada y cierra las demás reales', function () {
    $u = Usuario::factory()->create();
    $a = clienteConSesion($u);
    $b = clienteConSesion($u);

    Sesiones::cerrarDe($u, (string) $a->idSesion());

    $a->json('GET', '/')->assertOk();
    $b->json('GET', '/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
});

// Botón Atrás tras salir: Inertia cifra el historial y lo descarta al cerrar la sesión.
it('cifra el historial del navegador en las páginas autenticadas', function () {
    $c = clienteConSesion(Usuario::factory()->create());

    expect($c->inertia('GET', '/')->assertOk()->json('encryptHistory'))->toBeTrue();
});

it('al salir la página de ingreso ordena limpiar el historial', function () {
    $c = clienteConSesion(Usuario::factory()->create());

    $c->inertia('POST', '/logout')->assertRedirect('/login');

    expect($c->inertia('GET', '/login')->json('clearHistory'))->toBeTrue()
        ->and($c->inertia('GET', '/login')->json('clearHistory'))->toBeNull();
});

it('al terminar la sesión por desactivación también limpia el historial', function () {
    $u = Usuario::factory()->create();
    $c = clienteConSesion($u);
    $u->update(['activo' => false]);

    $c->inertia('GET', '/')->assertRedirect('/login');
    $login = $c->inertia('GET', '/login');

    expect($login->json('clearHistory'))->toBeTrue()
        ->and($login->json('props.mensaje'))->toBe('Su sesión terminó. Ingrese de nuevo.');
});

describe('RF-AUT-02 Duración máxima de la sesión', function () {
    it('a los 3 días y 1 segundo desde el ingreso vuelve al login como invitado', function () {
        ingresarComo(Usuario::factory()->create());

        travel(3)->days();
        travel(1)->seconds();

        get('/')->assertRedirect(route('login'));
        assertGuest();
    });

    it('una sesión autenticada sin hora de ingreso se cierra (falla cerrado)', function () {
        actingAs(Usuario::factory()->create())->get('/')->assertRedirect(route('login'));

        assertGuest();
    });

    it('el ingreso real deja la hora de ingreso para la petición siguiente', function () {
        $u = Usuario::factory()->create();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));

        get('/')->assertOk()->assertSessionHas('login_en');
    });
});

describe('RF-AUT-01 Evento de bloqueo', function () {
    it('dispara Lockout una sola vez por bloqueo', function () {
        Event::fake([Lockout::class]);
        $u = Usuario::factory()->create();

        foreach (range(1, 5) as $_) {
            post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'mala']);
        }

        Event::assertDispatchedTimes(Lockout::class, 1);

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertInvalid('usuario');

        Event::assertDispatchedTimes(Lockout::class, 1);
    });
});

it('la inactividad sale de SESSION_LIFETIME (480 minutos por defecto)', function () {
    expect(Entorno::config('session', ['SESSION_LIFETIME' => null])['lifetime'])->toBe(480)
        ->and(Entorno::config('session', ['SESSION_LIFETIME' => '120'])['lifetime'])->toBe(120);
});

it('al vencer la sesión por inactividad también limpia el historial', function () {
    $c = clienteConSesion(Usuario::factory()->create());
    travel(8 * 60 + 1)->minutes();

    $c->inertia('GET', '/')->assertRedirect('/login');
    $login = $c->inertia('GET', '/login');

    expect($login->json('clearHistory'))->toBeTrue()
        ->and($login->json('props.mensaje'))->toBe('Su sesión terminó. Ingrese de nuevo.');
});
