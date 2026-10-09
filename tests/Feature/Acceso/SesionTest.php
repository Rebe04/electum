<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Auditoria;
use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Console\Scheduling\Event as TareaProgramada;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Support\Cliente;
use Tests\Support\Entorno;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\seed;
use function Pest\Laravel\travel;
use function Pest\Laravel\withHeaders;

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

it('no borra sesiones vencidas a mitad de una petición (sin lotería de Laravel)', function () {
    // Con la lotería, la petición que encuentra su sesión vencida podía borrarla antes de guardar
    // el aviso y clearHistory: el login quedaba sin "Su sesión terminó." (2 % de las veces).
    // La limpieza la hace el scheduler (limpiar-sesiones, cada hora).
    expect(config('session.lottery'))->toBe([0, 100]);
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

/**
 * Cabeceras de una visita Inertia (la aplicación abierta en el navegador).
 *
 * @return array<string, string>
 */
function cabecerasInertia(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
    ];
}

/** Valor que AuthenticateSession guarda en la sesión para un hash de contraseña. */
function hashEnSesion(string $hash): string
{
    return guardWeb()->hashPasswordForCookie($hash);
}

/** @return array<string, string> */
function nuevaClave(string $actual = UsuarioFactory::CLAVE): array
{
    return ['current_password' => $actual, 'password' => 'Nueva2026x', 'password_confirmation' => 'Nueva2026x'];
}

describe('RF-AUT-02 Sesiones', function () {
    it('cambiar la contraseña expulsa a otra sesión en su siguiente petición', function () {
        $u = Usuario::factory()->create();
        $otroDispositivo = ['password_hash_web' => hashEnSesion($u->password)];

        sesionGuardadaDe($u, $otroDispositivo)->get(route('inicio'))->assertOk();

        ingresarComo($u)->put(route('clave.update'), nuevaClave())->assertValid();

        sesionGuardadaDe($u, $otroDispositivo)->get(route('inicio'))->assertRedirect(route('login'));
        assertGuest();
    });

    it('la otra sesión con la app abierta llega al ingreso con el aviso y sin historial', function () {
        $u = Usuario::factory()->create();
        $otroDispositivo = ['password_hash_web' => hashEnSesion($u->password)];

        ingresarComo($u)->put(route('clave.update'), nuevaClave())->assertValid();

        sesionGuardadaDe($u, $otroDispositivo)->withHeaders(cabecerasInertia())->get(route('inicio'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('mensaje', 'Su sesión terminó. Ingrese de nuevo.');

        expect(withHeaders(cabecerasInertia())->get(route('login'))->json('clearHistory'))->toBeTrue();
    });

    it('la sesión que cambió la contraseña sigue autenticada en la petición siguiente', function () {
        $u = Usuario::factory()->create();

        sesionGuardadaDe($u)->put(route('clave.update'), nuevaClave())->assertValid()->assertRedirect();

        Auth::forgetGuards();
        get(route('inicio'))->assertOk();
        assertAuthenticatedAs($u);
    });

    it('un usuario desactivado sale en su siguiente petición y queda como invitado', function () {
        $u = Usuario::factory()->create();
        sesionGuardadaDe($u)->get(route('inicio'))->assertOk();

        $u->update(['activo' => false]);

        Auth::forgetGuards();
        get(route('inicio'))->assertRedirect(route('login'));
        assertGuest();
    });

    it('un usuario desactivado con la app abierta llega al ingreso con el aviso y sin historial', function () {
        $u = Usuario::factory()->create();
        sesionGuardadaDe($u)->get(route('inicio'))->assertOk();

        $u->update(['activo' => false]);

        sesionGuardadaDe($u)->withHeaders(cabecerasInertia())->get(route('inicio'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('mensaje', 'Su sesión terminó. Ingrese de nuevo.');

        expect(withHeaders(cabecerasInertia())->get(route('login'))->json('clearHistory'))->toBeTrue();
    });

    it('campana:verificar no exige un driver de sesión', function () {
        seed(DatabaseSeeder::class);
        config(['session.driver' => 'file']);

        expect(Artisan::call('campana:verificar'))->toBe(0);
    });

    it('la tarea limpiar-sesiones corre cada hora y borra las sesiones vencidas', function () {
        config(['session.driver' => 'database']);
        $fila = fn (string $id, int $hace) => ['id' => $id, 'payload' => '', 'last_activity' => now()->subMinutes($hace)->getTimestamp()];
        DB::table('sessions')->insert([$fila('vieja', 481), $fila('viva', 479)]);

        $tarea = collect(app(Schedule::class)->events())->first(fn (TareaProgramada $e) => $e->description === 'limpiar-sesiones');
        assert($tarea instanceof TareaProgramada);
        expect($tarea->expression)->toBe('0 * * * *');

        $tarea->run(app());

        expect(DB::table('sessions')->pluck('id')->all())->toBe(['viva']);
    });
});
