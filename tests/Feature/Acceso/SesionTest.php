<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Console\Scheduling\Event as TareaProgramada;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\Entorno;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\seed;
use function Pest\Laravel\travel;
use function Pest\Laravel\withCookie;
use function Pest\Laravel\withHeaders;

describe('RF-AUT-03 Cerrar sesión', function () {
    it('salir invalida la sesión, audita cierre_sesion y vuelve al login', function () {
        $u = Usuario::factory()->create();
        $antes = Str::random(40);
        $cookie = config('session.cookie');

        ingresarComo($u)->withCookie($cookie, $antes)->get(route('cuenta'))->assertOk();
        expect(session()->getId())->toBe($antes);

        withCookie($cookie, $antes)->post(route('logout'))->assertRedirect(route('login'));

        assertGuest();
        expect(session()->getId())->not->toBe($antes)
            ->and(session()->has('login_en'))->toBeFalse()
            ->and(Auditoria::query()->where('accion', 'cierre_sesion')->pluck('usuario_id')->all())->toBe([$u->id]);
    });

    it('se permite con la contraseña temporal pendiente', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create())
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        assertGuest();
    });

    it('un envío de salir con la sesión vencida vuelve al login con el aviso', function () {
        freezeTime();
        ingresarComo(Usuario::factory()->create());
        travel(3)->days();
        travel(1)->seconds();

        withHeaders(cabecerasInertia())->post(route('logout'))
            ->assertRedirect(route('login'))
            ->assertInertiaFlash('toast', ['tipo' => 'aviso', 'mensaje' => 'Su sesión terminó. Ingrese de nuevo.']);
    });

    // Botón Atrás tras salir: Inertia cifra el historial y lo descarta al cerrar la sesión.
    it('cifra el historial del navegador en las páginas autenticadas', function () {
        ingresarComo(Usuario::factory()->create())
            ->withHeaders(cabecerasInertia())->get(route('cuenta'))
            ->assertOk()
            ->assertJsonPath('encryptHistory', true);
    });

    it('al salir la página de ingreso ordena limpiar el historial una sola vez', function () {
        ingresarComo(Usuario::factory()->create())
            ->withHeaders(cabecerasInertia())->post(route('logout'))
            ->assertRedirect(route('login'));

        withHeaders(cabecerasInertia())->get(route('login'))->assertJsonPath('clearHistory', true);
        withHeaders(cabecerasInertia())->get(route('login'))->assertJsonMissingPath('clearHistory');
    });
});

it('desactiva la lotería de limpieza de sesiones de Laravel (la hace el scheduler)', function () {
    // Con la lotería, la petición que encuentra su sesión vencida podía borrarla antes de guardar
    // el aviso y clearHistory: el login quedaba sin "Su sesión terminó." (2 % de las veces).
    // La limpieza la hace el scheduler (limpiar-sesiones, cada hora).
    expect(config('session.lottery'))->toBe([0, 100]);
});

describe('RF-AUT-02 Inactividad (SESSION_LIFETIME)', function () {
    it('una sesión inactiva más de 480 minutos es rechazada con 401', function () {
        $id = sesionEnBase(Usuario::factory()->create(), 481);

        withCookie(config('session.cookie'), $id)->withCredentials()->getJson('/')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    });

    it('una sesión con actividad hace 479 minutos sigue válida', function () {
        $id = sesionEnBase(Usuario::factory()->create(), 479);

        withCookie(config('session.cookie'), $id)->withCredentials()->getJson(route('cuenta'))->assertOk();
    });

    it('al vencer por inactividad con la app abierta avisa y el ingreso limpia el historial', function () {
        $id = sesionEnBase(Usuario::factory()->create(), 481);

        withCookie(config('session.cookie'), $id)->withHeaders(cabecerasInertia())->get(route('inicio'))
            ->assertRedirect(route('login'))
            ->assertInertiaFlash('toast', ['tipo' => 'aviso', 'mensaje' => 'Su sesión terminó. Ingrese de nuevo.']);

        withHeaders(cabecerasInertia())->get(route('login'))->assertJsonPath('clearHistory', true);
    });

    it('un invitado con la app abierta recibe el mismo aviso y el ingreso limpia el historial', function () {
        withHeaders(cabecerasInertia())->get(route('inicio'))
            ->assertRedirect(route('login'))
            ->assertInertiaFlash('toast', ['tipo' => 'aviso', 'mensaje' => 'Su sesión terminó. Ingrese de nuevo.']);

        withHeaders(cabecerasInertia())->get(route('login'))->assertJsonPath('clearHistory', true);
    });
});

describe('RF-AUT-02 Límite de 3 días desde el ingreso', function () {
    it('no se renueva con la actividad: tras 72 h de trabajo continuo se expulsa', function () {
        freezeTime();
        ingresarComo(Usuario::factory()->create());

        travel(1)->days();
        get(route('cuenta'))->assertOk();
        travel(1)->days();
        get(route('cuenta'))->assertOk();
        travel(1)->days();
        travel(1)->seconds();

        get('/')->assertRedirect(route('login'));
        assertGuest();
    });

    it('exactamente a los 3 días sigue válida y 1 segundo después vuelve al ingreso como invitado', function () {
        freezeTime();
        ingresarComo(Usuario::factory()->create());

        travel(3)->days();
        get(route('cuenta'))->assertOk();

        travel(1)->seconds();
        get(route('cuenta'))->assertRedirect(route('login'));
        assertGuest();
    });
});

describe('RF-AUT-02 Duración máxima de la sesión', function () {
    it('una sesión autenticada sin hora de ingreso se cierra (falla cerrado)', function () {
        actingAs(Usuario::factory()->create())->get('/')->assertRedirect(route('login'));

        assertGuest();
    });

    it('solo el límite de días (o la falta de hora de ingreso) audita cierre_sesion', function () {
        $cierres = fn (Usuario $u): int => Auditoria::query()->where('accion', 'cierre_sesion')->where('usuario_id', $u->id)->count();

        $vencida = Usuario::factory()->create();
        ingresarComo($vencida)->withSession(['login_en' => now()->subDays(3)->subSecond()->getTimestamp()])
            ->get('/')->assertRedirect(route('login'));

        Auth::forgetGuards();
        $sinHora = Usuario::factory()->create();
        actingAs($sinHora)->get('/')->assertRedirect(route('login'));

        $desactivada = Usuario::factory()->create();
        $desactivada->update(['activo' => false]);
        sesionGuardadaDe($desactivada)->get('/')->assertRedirect(route('login'));

        $claveCambiada = Usuario::factory()->create();
        $otroDispositivo = ['password_hash_web' => hashEnSesion($claveCambiada->password)];
        $claveCambiada->forceFill(['password' => 'OtraClave2026'])->save();
        sesionGuardadaDe($claveCambiada, $otroDispositivo)->get('/')->assertRedirect(route('login'));

        expect($cierres($vencida))->toBe(1)
            ->and($cierres($sinHora))->toBe(1)
            ->and($cierres($desactivada))->toBe(0)
            ->and($cierres($claveCambiada))->toBe(0);
    });

    it('el ingreso real deja la hora de ingreso para la petición siguiente', function () {
        $u = Usuario::factory()->create();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));

        get(route('cuenta'))->assertOk()->assertSessionHas('login_en');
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

        sesionGuardadaDe($u, $otroDispositivo)->get(route('cuenta'))->assertOk();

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
            ->assertInertiaFlash('toast', ['tipo' => 'aviso', 'mensaje' => 'Su sesión terminó. Ingrese de nuevo.']);

        expect(withHeaders(cabecerasInertia())->get(route('login'))->json('clearHistory'))->toBeTrue();
    });

    it('la sesión que cambió la contraseña sigue autenticada en la petición siguiente', function () {
        $u = Usuario::factory()->create();

        sesionGuardadaDe($u)->put(route('clave.update'), nuevaClave())->assertValid()->assertRedirect();

        Auth::forgetGuards();
        get(route('cuenta'))->assertOk();
        assertAuthenticatedAs($u);
    });

    it('un usuario desactivado sale en su siguiente petición y queda como invitado', function () {
        $u = Usuario::factory()->create();
        sesionGuardadaDe($u)->get(route('cuenta'))->assertOk();

        $u->update(['activo' => false]);

        Auth::forgetGuards();
        get(route('inicio'))->assertRedirect(route('login'));
        assertGuest();
    });

    it('un usuario desactivado con la app abierta llega al ingreso con el aviso y sin historial', function () {
        $u = Usuario::factory()->create();
        sesionGuardadaDe($u)->get(route('cuenta'))->assertOk();

        $u->update(['activo' => false]);

        sesionGuardadaDe($u)->withHeaders(cabecerasInertia())->get(route('inicio'))
            ->assertRedirect(route('login'))
            ->assertInertiaFlash('toast', ['tipo' => 'aviso', 'mensaje' => 'Su sesión terminó. Ingrese de nuevo.']);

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
