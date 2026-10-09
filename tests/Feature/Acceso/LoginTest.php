<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Cliente;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\from;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\withServerVariables;

function ultimaAuditoria(string $accion): ?Auditoria
{
    return Auditoria::query()->where('accion', $accion)->latest('id')->first();
}

it('ingresa sin distinguir mayúsculas y recortando espacios', function () {
    $u = Usuario::factory()->create(['codigo' => 'L-002', 'usuario' => 'L-002']);

    post('/login', ['usuario' => ' l-002 ', 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    assertAuthenticatedAs($u);
});

it('al ingresar reinicia intentos, guarda último acceso, inicio de sesión y audita', function () {
    freezeTime();
    $u = Usuario::factory()->create(['intentos_fallidos' => 3]);

    post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    $u->refresh();
    expect($u->intentos_fallidos)->toBe(0)
        ->and($u->bloqueado_hasta)->toBeNull()
        ->and($u->ultimo_acceso?->getTimestamp())->toBe(now()->getTimestamp())
        ->and(session('login_en'))->toBe(now()->getTimestamp())
        ->and(ultimaAuditoria('inicio_sesion')?->usuario_id)->toBe($u->id)
        ->and(ultimaAuditoria('inicio_sesion')?->ip)->toBe('127.0.0.1');
});

it('con contraseña temporal lleva a cambiarla', function () {
    $u = Usuario::factory()->conClaveTemporal()->create();

    post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/cambiar-clave');
});

it('regenera el identificador de sesión al ingresar', function () {
    $u = Usuario::factory()->create();
    $c = new Cliente;
    $c->inertia('GET', '/login');
    $antes = $c->idSesion();

    $c->inertia('POST', '/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    expect($c->idSesion())->not->toBeNull()->and($c->idSesion())->not->toBe($antes);
});

it('usuario inexistente: 401 y auditoría con el texto escrito', function () {
    postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])->assertUnauthorized();

    $a = ultimaAuditoria('login_fallido');
    expect($a?->usuario_id)->toBeNull()->and($a?->detalle)->toBe('usuario: nadie');
});

it('recorta a 60 caracteres el usuario auditado', function () {
    postJson('/login', ['usuario' => str_repeat('x', 80), 'clave' => 'x'])->assertUnauthorized();

    expect(ultimaAuditoria('login_fallido')?->detalle)->toBe('usuario: '.str_repeat('x', 60));
});

it('campos vacíos: 401 y auditoría con usuario vacío', function () {
    postJson('/login', [])->assertUnauthorized()
        ->assertExactJson(['error' => 'Usuario o contraseña incorrectos.']);

    expect(ultimaAuditoria('login_fallido')?->detalle)->toBe('usuario: ');
});

it('usuario inactivo se trata como inexistente', function () {
    $u = Usuario::factory()->inactivo()->create();

    postJson('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertUnauthorized()
        ->assertExactJson(['error' => 'Usuario o contraseña incorrectos.']);

    expect(ultimaAuditoria('login_fallido')?->usuario_id)->toBeNull();
    assertGuest();
});

it('clave errada suma un intento y audita login_fallido del usuario', function () {
    $u = Usuario::factory()->create();

    postJson('/login', ['usuario' => $u->usuario, 'clave' => 'mala'])->assertUnauthorized();

    expect($u->refresh()->intentos_fallidos)->toBe(1)
        ->and(ultimaAuditoria('login_fallido')?->usuario_id)->toBe($u->id)
        ->and(ultimaAuditoria('login_fallido')?->detalle)->toBeNull();
});

it('bloquea la cuenta al 5.º intento por 15 minutos', function () {
    freezeTime();
    $u = Usuario::factory()->create();

    foreach (range(1, 4) as $_) {
        postJson('/login', ['usuario' => $u->usuario, 'clave' => 'mala'])
            ->assertExactJson(['error' => 'Usuario o contraseña incorrectos.']);
    }

    postJson('/login', ['usuario' => $u->usuario, 'clave' => 'mala'])
        ->assertUnauthorized()
        ->assertExactJson(['error' => 'Demasiados intentos. La cuenta quedó bloqueada 15 minutos.']);

    $u->refresh();
    expect($u->intentos_fallidos)->toBe(0)
        ->and($u->bloqueado_hasta?->getTimestamp())->toBe(now()->addMinutes(15)->getTimestamp())
        ->and(ultimaAuditoria('cuenta_bloqueada')?->usuario_id)->toBe($u->id);

    // Bloqueada: ni con la clave correcta (se evalúa antes de verificar la clave).
    postJson('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])
        ->assertStatus(429)
        ->assertExactJson(['error' => 'La cuenta está bloqueada temporalmente por intentos fallidos. Intente más tarde.']);

    travel(15 * 60 + 1)->seconds();

    post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');
});

it('limita a 30 intentos por IP cada 15 minutos', function () {
    foreach (range(1, 30) as $_) {
        postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])->assertUnauthorized();
    }

    postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])
        ->assertStatus(429)
        ->assertExactJson(['error' => 'Demasiados intentos desde esta conexión. Espere 15 minutos.']);

    withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
        ->postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])
        ->assertUnauthorized();
});

it('en el formulario el error vuelve al login', function () {
    from('/login')->post('/login', ['usuario' => 'nadie', 'clave' => 'x'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['error' => 'Usuario o contraseña incorrectos.']);
});

it('con sesión abierta, /login y POST /login vuelven al inicio sin auditar', function () {
    $u = Usuario::factory()->create();

    actingAs($u)->get('/login')->assertRedirect('/');
    actingAs($u)->post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    expect(Auditoria::query()->count())->toBe(0);
});

it('muestra el login con la prop mensaje', function () {
    get('/login')->assertInertia(fn (Assert $p) => $p->component('auth/login')->where('mensaje', null));
});

it('el usuario inexistente reutiliza un hash de relleno en caché sin recalcularlo', function () {
    $clave = 'acceso.hash_relleno.'.md5((string) json_encode(config('hashing')));
    Cache::forget($clave);

    postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])->assertUnauthorized();
    expect(Cache::has($clave))->toBeTrue();

    $espia = Hash::spy();
    postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])->assertUnauthorized();

    $espia->shouldNotHaveReceived('make');
});

it('audita el usuario escrito sin recortar', function () {
    postJson('/login', ['usuario' => ' nadie ', 'clave' => 'x'])->assertUnauthorized();

    expect(ultimaAuditoria('login_fallido')?->detalle)->toBe('usuario:  nadie ');
});

it('no recorta la contraseña', function () {
    $u = Usuario::factory()->create(['password' => ' Clave12345 ']);

    postJson('/login', ['usuario' => $u->usuario, 'clave' => 'Clave12345'])->assertUnauthorized();
    post('/login', ['usuario' => $u->usuario, 'clave' => ' Clave12345 '])
        ->assertRedirect('/')
        ->assertSessionHasNoErrors();
    assertAuthenticatedAs($u);
});

it('al bloquear escribe el contador en 0 aunque el modelo en memoria no lo refleje', function () {
    $u = Usuario::factory()->create();
    DB::table('usuarios')->where('id', $u->id)->update(['intentos_fallidos' => 4]);

    postJson('/login', ['usuario' => $u->usuario, 'clave' => 'mala'])->assertUnauthorized();

    expect(DB::table('usuarios')->where('id', $u->id)->value('intentos_fallidos'))->toBe(0)
        ->and($u->refresh()->bloqueado_hasta)->not->toBeNull();
});

it('al ingresar deja el contador en 0 en la base de datos', function () {
    $u = Usuario::factory()->create(['intentos_fallidos' => 2]);

    post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    expect(DB::table('usuarios')->where('id', $u->id)->value('intentos_fallidos'))->toBe(0);
});

it('el 5.º fallo audita 4 login_fallido y 1 cuenta_bloqueada; bloqueada o limitada no audita', function () {
    $u = Usuario::factory()->create();

    foreach (range(1, 5) as $_) {
        postJson('/login', ['usuario' => $u->usuario, 'clave' => 'mala'])->assertUnauthorized();
    }

    expect(Auditoria::query()->where('accion', 'login_fallido')->where('usuario_id', $u->id)->count())->toBe(4)
        ->and(Auditoria::query()->where('accion', 'cuenta_bloqueada')->count())->toBe(1);

    $total = Auditoria::query()->count();
    postJson('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertStatus(429);
    expect(Auditoria::query()->count())->toBe($total);
});

it('la petición bloqueada por IP no audita', function () {
    foreach (range(1, 30) as $_) {
        postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])->assertUnauthorized();
    }
    postJson('/login', ['usuario' => 'nadie', 'clave' => 'x'])->assertStatus(429);

    expect(Auditoria::query()->where('accion', 'login_fallido')->count())->toBe(30);
});

it('vuelve a calcular el hash al ingresar si los parámetros cambiaron', function () {
    $u = Usuario::factory()->create();
    $viejo = Hash::driver('argon2id')->make(UsuarioFactory::CLAVE, ['memory' => 2048, 'time' => 2]);
    DB::table('usuarios')->where('id', $u->id)->update(['password' => $viejo]);

    post('/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/');

    $nuevo = (string) DB::table('usuarios')->where('id', $u->id)->value('password');
    expect($nuevo)->not->toBe($viejo)->and(Hash::check(UsuarioFactory::CLAVE, $nuevo))->toBeTrue();
});
