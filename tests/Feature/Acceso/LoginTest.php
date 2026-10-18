<?php

declare(strict_types=1);

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Auditoria;
use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Entorno;

use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\travel;
use function Pest\Laravel\withCookie;
use function Pest\Laravel\withServerVariables;
use function Pest\Laravel\withSession;

function ultimaAuditoria(string $accion): ?Auditoria
{
    return Auditoria::query()->where('accion', $accion)->latest('id')->first();
}

function contarAuditoria(string $accion): int
{
    return Auditoria::query()->where('accion', $accion)->count();
}

describe('RF-AUT-01 Ingreso', function () {
    it('tras una sesión terminada en otra página, el ingreso lleva siempre al inicio', function () {
        Route::middleware(['web', 'auth'])->get('/_prueba/x', fn () => 'ok');
        $u = Usuario::factory()->create();

        get('/_prueba/x')->assertRedirect(route('login'));

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));
    });

    it('no restaura una URL pretendida de otra persona en el mismo dispositivo', function () {
        $u = Usuario::factory()->create();

        withSession(['url.intended' => url('/_prueba/de-otro-rol')])
            ->post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));
    });

    it('ingresa, guarda el último acceso y la hora de ingreso, y audita inicio_sesion con la IP', function () {
        freezeTime();
        $u = Usuario::factory()->create();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('inicio'));

        assertAuthenticatedAs($u);
        expect($u->refresh()->ultimo_acceso?->getTimestamp())->toBe(now()->getTimestamp())
            ->and(session('login_en'))->toBe(now()->getTimestamp())
            ->and(ultimaAuditoria('inicio_sesion')?->usuario_id)->toBe($u->id)
            ->and(ultimaAuditoria('inicio_sesion')?->ip)->toBe('127.0.0.1')
            ->and(contarAuditoria('inicio_sesion'))->toBe(1);
    });

    it('regenera el identificador de sesión al ingresar', function () {
        $u = Usuario::factory()->create();
        $antes = Str::random(40);
        $cookie = config('session.cookie');

        withCookie($cookie, $antes)->get(route('login'))->assertOk();
        expect(session()->getId())->toBe($antes);

        withCookie($cookie, $antes)
            ->post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));

        expect(session()->getId())->not->toBe($antes);
    });

    it('no distingue mayúsculas en el usuario: ADMIN entra a la cuenta admin', function () {
        $u = Usuario::factory()->admin()->create(['usuario' => 'admin']);

        post(route('login.store'), ['usuario' => 'ADMIN', 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));

        assertAuthenticatedAs($u);
    });

    it('recorta los espacios al borde del usuario', function () {
        $u = Usuario::factory()->create(['usuario' => 'L-002', 'codigo' => 'L-002']);

        post(route('login.store'), ['usuario' => ' l-002 ', 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));

        assertAuthenticatedAs($u);
    });

    it('con clave errada responde auth.failed en el campo usuario y audita login_fallido del usuario', function () {
        $u = Usuario::factory()->create();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'mala'])
            ->assertInvalid(['usuario' => __('auth.failed')])
            ->assertSessionHasInput('usuario', $u->usuario)
            ->assertSessionMissing('_old_input.password');

        assertGuest();
        expect(ultimaAuditoria('login_fallido')?->usuario_id)->toBe($u->id)
            ->and(ultimaAuditoria('login_fallido')?->detalle)->toBeNull();
    });

    it('con usuario inexistente responde el mismo error y audita el texto escrito', function () {
        post(route('login.store'), ['usuario' => 'noexiste', 'password' => 'x'])
            ->assertInvalid(['usuario' => __('auth.failed')]);

        assertGuest();
        $a = ultimaAuditoria('login_fallido');
        expect($a?->usuario_id)->toBeNull()->and($a?->detalle)->toBe('usuario: noexiste');
    });

    it('audita completo un usuario escrito de 60 caracteres; uno de 61 se rechaza sin intentar ni auditar', function () {
        post(route('login.store'), ['usuario' => str_repeat('ñ', 60), 'password' => 'x'])
            ->assertInvalid(['usuario' => __('auth.failed')]);

        expect(ultimaAuditoria('login_fallido')?->detalle)->toBe('usuario: '.str_repeat('ñ', 60));

        $total = Auditoria::query()->count();

        post(route('login.store'), ['usuario' => str_repeat('ñ', 61), 'password' => 'x'])
            ->assertInvalid(['usuario' => 'El campo usuario no debe ser mayor que 60 caracteres.']);

        expect(Auditoria::query()->count())->toBe($total);
    });

    it('responde al usuario inactivo igual que a uno inexistente, pero audita el intento con su cuenta', function () {
        $u = Usuario::factory()->inactivo()->create();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertInvalid(['usuario' => __('auth.failed')]);

        assertGuest();
        expect(ultimaAuditoria('login_fallido')?->usuario_id)->toBe($u->id)
            ->and(ultimaAuditoria('login_fallido')?->detalle)->toBeNull();
    });

    it('login_fallido y cuenta_bloqueada auditan la misma cuenta inactiva', function () {
        $u = Usuario::factory()->inactivo()->create();

        foreach (range(1, 5) as $_) {
            post(route('login.store'), ['usuario' => strtoupper($u->usuario), 'password' => 'mala']);
        }

        expect(Auditoria::query()->whereIn('accion', ['login_fallido', 'cuenta_bloqueada'])->pluck('usuario_id')->unique()->all())
            ->toBe([$u->id])
            ->and(contarAuditoria('cuenta_bloqueada'))->toBe(1);
    });

    it('bloquea la cuenta al 5.º fallo: audita cuenta_bloqueada una vez y ni la clave correcta entra', function () {
        $u = Usuario::factory()->create();

        foreach (range(1, 5) as $_) {
            post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'mala'])
                ->assertInvalid(['usuario' => __('auth.failed')]);
        }

        expect(contarAuditoria('cuenta_bloqueada'))->toBe(1)
            ->and(ultimaAuditoria('cuenta_bloqueada')?->usuario_id)->toBe($u->id)
            ->and(contarAuditoria('login_fallido'))->toBe(5);

        $total = Auditoria::query()->count();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertInvalid(['usuario' => 'Demasiados intentos. Intente de nuevo en 15 minutos.']);

        assertGuest();
        expect(contarAuditoria('cuenta_bloqueada'))->toBe(1)
            ->and(Auditoria::query()->count())->toBe($total);
    });

    it('el bloqueo es de la cuenta sin distinguir mayúsculas ni espacios', function () {
        $u = Usuario::factory()->admin()->create(['usuario' => 'admin']);

        foreach (['ADMIN', 'Admin', ' admin', 'aDmin ', 'admin'] as $escrito) {
            post(route('login.store'), ['usuario' => $escrito, 'password' => 'mala']);
        }

        post(route('login.store'), ['usuario' => 'admin', 'password' => UsuarioFactory::CLAVE])
            ->assertInvalid(['usuario' => 'Demasiados intentos. Intente de nuevo en 15 minutos.']);

        assertGuest();
        expect(LoginRequest::claveLimite('  ADMIN '))->toBe(LoginRequest::claveLimite('admin'))
            ->and(contarAuditoria('cuenta_bloqueada'))->toBe(1)
            ->and(ultimaAuditoria('cuenta_bloqueada')?->usuario_id)->toBe($u->id);
    });

    it('una variante con İ no entra a la cuenta ni esquiva su bloqueo', function () {
        Usuario::factory()->admin()->create(['usuario' => 'admin']);

        foreach (range(1, 5) as $_) {
            post(route('login.store'), ['usuario' => 'admin', 'password' => 'mala']);
        }

        post(route('login.store'), ['usuario' => 'admİn', 'password' => UsuarioFactory::CLAVE])
            ->assertInvalid('usuario');
        assertGuest();

        expect(LoginRequest::bloqueada('admin'))->toBeTrue()
            ->and(LoginRequest::claveLimite('admİn'))->not->toBe(LoginRequest::claveLimite('admin'));
    });

    it('el bloqueo dura 15 minutos desde el 5.º fallo, no desde el primero', function () {
        $u = Usuario::factory()->create();

        foreach (range(1, 4) as $_) {
            post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'mala']);
        }

        travel(14)->minutes();
        post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'mala'])
            ->assertInvalid(['usuario' => __('auth.failed')]);

        travel(14)->minutes(); // t = 28 min
        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertInvalid(['usuario' => 'Demasiados intentos. Intente de nuevo en 1 minuto.']);
        assertGuest();

        travel(61)->seconds(); // t = 29 min + 1 s
        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('inicio'));
        assertAuthenticatedAs($u);
        expect(contarAuditoria('cuenta_bloqueada'))->toBe(1);
    });

    it('el aviso de bloqueo redondea hacia arriba y nunca dice 0 minutos', function (int $segundos, int $minutos) {
        expect(LoginRequest::minutosRestantes($segundos))->toBe($minutos);
    })->with([
        '0 s' => [0, 1],
        '1 s' => [1, 1],
        '60 s' => [60, 1],
        '61 s' => [61, 2],
        '900 s' => [900, 15],
    ]);

    it('el aviso de bloqueo dice "minuto" en singular y "minutos" en plural', function () {
        expect(trans_choice('auth.throttle', 1, ['minutes' => 1]))->toBe('Demasiados intentos. Intente de nuevo en 1 minuto.')
            ->and(trans_choice('auth.throttle', 2, ['minutes' => 2]))->toBe('Demasiados intentos. Intente de nuevo en 2 minutos.');
    });

    it('pasados 15 minutos la clave correcta vuelve a entrar', function () {
        $u = Usuario::factory()->create();

        foreach (range(1, 5) as $_) {
            post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'mala']);
        }

        travel(15)->minutes();
        travel(1)->seconds();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('inicio'));

        assertAuthenticatedAs($u);
    });

    it('limita a 30 intentos por IP cada 15 minutos sin autenticar ni auditar el intento 31', function () {
        $u = Usuario::factory()->create();

        foreach (range(1, 30) as $i) {
            post(route('login.store'), ['usuario' => "nadie{$i}", 'password' => 'x'])
                ->assertInvalid(['usuario' => __('auth.failed')]);
        }

        $total = Auditoria::query()->count();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect()
            ->assertInvalid(['usuario' => 'Demasiados intentos. Intente de nuevo en 15 minutos.']);

        assertGuest();
        expect(Auditoria::query()->count())->toBe($total);

        withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));

        assertAuthenticatedAs($u);
    });

    it('MEJORA-08: los ingresos correctos no cuentan para el límite por IP', function () {
        $usuarios = Usuario::factory()->count(40)->create();

        foreach ($usuarios as $u) {
            post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
                ->assertRedirect(route('inicio'));
            guardWeb()->logout();
        }

        foreach (range(1, 29) as $i) {
            post(route('login.store'), ['usuario' => "nadie{$i}", 'password' => 'x'])
                ->assertInvalid(['usuario' => __('auth.failed')]);
        }

        post(route('login.store'), ['usuario' => $usuarios[0]->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));
        guardWeb()->logout();

        post(route('login.store'), ['usuario' => 'nadie30', 'password' => 'x'])->assertInvalid(['usuario' => __('auth.failed')]);
        post(route('login.store'), ['usuario' => $usuarios[1]->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertInvalid(['usuario' => 'Demasiados intentos. Intente de nuevo en 15 minutos.']);
        assertGuest();
    });

    it('compara la contraseña tal cual, sin recortar los espacios al borde', function () {
        $u = Usuario::factory()->create(['password' => ' clave1234 ']);

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => 'clave1234'])
            ->assertInvalid(['usuario' => __('auth.failed')]);
        assertGuest();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => ' clave1234 '])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('inicio'));
        assertAuthenticatedAs($u);
    });

    it('exige el usuario y la contraseña con los mensajes de validación en español', function () {
        post(route('login.store'), ['password' => 'x'])
            ->assertInvalid(['usuario' => __('validation.required', ['attribute' => __('validation.attributes.usuario')])]);

        post(route('login.store'), ['usuario' => 'admin'])
            ->assertInvalid(['password' => __('validation.required', ['attribute' => __('validation.attributes.password')])]);

        expect(Auditoria::query()->count())->toBe(0);
    });

    it('con contraseña temporal entra y luego lleva a cambiarla', function () {
        $u = Usuario::factory()->conClaveTemporal()->create();

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));

        get(route('inicio'))->assertRedirect(route('clave.edit'));
    });

    it('vuelve a calcular el hash al ingresar si cambiaron los parámetros', function () {
        $u = Usuario::factory()->create();
        $viejo = Hash::driver('argon2id')->make(UsuarioFactory::CLAVE, ['memory' => 2048, 'time' => 2]);
        DB::table('usuarios')->where('id', $u->id)->update(['password' => $viejo]);

        post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect(route('inicio'));

        $nuevo = (string) DB::table('usuarios')->where('id', $u->id)->value('password');
        expect($nuevo)->not->toBe($viejo)->and(Hash::check(UsuarioFactory::CLAVE, $nuevo))->toBeTrue();
    });

    it('con sesión abierta, /login y el envío vuelven al inicio sin auditar', function () {
        $u = Usuario::factory()->create();

        ingresarComo($u)->get(route('login'))->assertRedirect('/');
        ingresarComo($u)->post(route('login.store'), ['usuario' => $u->usuario, 'password' => UsuarioFactory::CLAVE])
            ->assertRedirect('/');

        expect(Auditoria::query()->count())->toBe(0);
    });

    it('iguala el tiempo de los fallos con un timebox de al menos 1 s por defecto', function () {
        $auth = Entorno::config('auth', ['AUTH_TIMEBOX_DURATION' => null]);

        expect($auth['timebox_duration'])->toBeInt()->toBeGreaterThanOrEqual(1_000_000)
            ->and(Entorno::config('auth', ['AUTH_TIMEBOX_DURATION' => '1000'])['timebox_duration'])->toBe(1000);
    });

    it('muestra el formulario de ingreso', function () {
        get(route('login'))->assertInertia(fn (Assert $p) => $p->component('auth/login')->missing('mensaje'));
    });
});
