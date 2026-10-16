<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Auditoria;
use App\Models\Municipio;
use App\Models\Usuario;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as FoundationTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Support\SessionKey;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withSession;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** Sesión autenticada como la deja un ingreso real (incluye el inicio para el límite de 3 días). */
function ingresarComo(Usuario $usuario): TestCase
{
    return casoActual(actingAs($usuario)->withSession(['login_en' => now()->getTimestamp()]));
}

/**
 * Las funciones de Pest\Laravel declaran el TestCase del framework; las pruebas de Feature
 * extienden Tests\TestCase (arriba), así que se comprueba y se devuelve con ese tipo.
 */
function casoActual(FoundationTestCase $caso): TestCase
{
    if (! $caso instanceof TestCase) {
        throw new LogicException('La prueba debe extender Tests\\TestCase.');
    }

    return $caso;
}

/** Guard de sesión de la aplicación (`web`). */
function guardWeb(): SessionGuard
{
    return Auth::guard('web');
}

/**
 * Petición "en frío" de un dispositivo con la sesión de $usuario abierta: el guard se olvida y
 * vuelve a buscar la cuenta con el id guardado en la sesión, como en un proceso PHP nuevo.
 *
 * @param  array<string, mixed>  $datos  claves adicionales de la sesión (p. ej. `password_hash_web`)
 */
function sesionGuardadaDe(Usuario $usuario, array $datos = []): TestCase
{
    Auth::forgetGuards();

    return casoActual(withSession([
        guardWeb()->getName() => $usuario->getKey(),
        'login_en' => now()->getTimestamp(),
        ...$datos,
    ]));
}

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

/** En pruebas Laravel omite la verificación de origen/CSRF; aquí se activa la real. */
function activarCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

/**
 * Sesión de $usuario guardada en la tabla `sessions`, con su última actividad hace $minutos.
 * Devuelve el id que el navegador enviaría en la cookie (`withCookie(config('session.cookie'), $id)`).
 */
function sesionEnBase(Usuario $usuario, int $minutos): string
{
    config(['session.driver' => 'database']);
    $id = Str::random(40);

    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $usuario->getKey(),
        'payload' => base64_encode(json_encode([
            '_token' => Str::random(40),
            'login_web_'.sha1(SessionGuard::class) => $usuario->getKey(),
            'login_en' => now()->getTimestamp(),
        ], JSON_THROW_ON_ERROR)),
        'last_activity' => now()->subMinutes($minutos)->getTimestamp(),
    ]);

    return $id;
}

/**
 * Registra las pantallas del menú (RF-SIS-07) que aún no existen, con los nombres y capacidades de
 * doc 05 §2, como quedarán en F5–F12. Responden "ok"; solo sirven para el menú, el inicio y los 403.
 */
function registrarPantallasDelMenu(): void
{
    $pantallas = [
        'referidos.create' => ['/registrar', 'registrar'],
        'referidos.index' => ['/registros', 'registrar'],
        'duplicados.index' => ['/duplicados', 'supervisar'],
        'testigos.index' => ['/testigos', 'supervisar'],
        'diae.index' => ['/dia-e', 'supervisar'],
        'informes.index' => ['/informes', 'registrar'],
        'auditoria.index' => ['/auditoria', 'administrar'],
        'mesas.index' => ['/mesas', 'reportar-e14'],
    ];

    foreach ($pantallas as $nombre => [$uri, $gate]) {
        Route::middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada', "can:{$gate}"])
            ->get($uri, fn () => 'ok')->name($nombre);
    }

    Route::getRoutes()->refreshNameLookups();
}

/**
 * Detalles auditados con la acción $accion, en orden.
 *
 * @return list<string|null>
 */
function detallesDeAuditoria(string $accion): array
{
    return array_values(Auditoria::query()->where('accion', $accion)->orderBy('id')->get()
        ->map(fn (Auditoria $fila): ?string => $fila->detalle)->all());
}

/** Municipio predeterminado de la configuración de pruebas (RN-13). */
function sanMartin(): Municipio
{
    return Municipio::query()->firstOrCreate(['departamento' => 'Meta', 'nombre' => 'San Martín']);
}

function granada(): Municipio
{
    return Municipio::query()->firstOrCreate(['departamento' => 'Meta', 'nombre' => 'Granada']);
}

/** Contraseña temporal que imprime un comando de consola (RF-AUT-09, RF-AUT-10). */
function claveImpresa(string $salida): string
{
    preg_match('/Contraseña temporal: ([A-Za-z0-9]{5}-[A-Za-z0-9]{5})/', $salida, $m);

    return $m[1] ?? '';
}

/**
 * Dato flash de Inertia que dejó la respuesta (p. ej. `credenciales`).
 *
 * @param  TestResponse<Response>  $respuesta
 */
function flashInertia(TestResponse $respuesta, string $clave): mixed
{
    $respuesta->assertRedirect();
    $flash = app('session.store')->get(SessionKey::FLASH_DATA, []);

    return is_array($flash) ? ($flash[$clave] ?? null) : null;
}
