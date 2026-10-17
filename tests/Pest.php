<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Auditoria;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as FoundationTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
 * doc 05 §2, como quedarán en F8–F12. Responden "ok"; solo sirven para el menú, el inicio y los 403.
 */
function registrarPantallasDelMenu(): void
{
    $pantallas = [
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

/**
 * Carga de rendimiento (grupo `rendimiento`): 100.000 referidos repartidos entre $lideres; 1 de cada
 * 7 sin mesa y 1 de cada 50 descartado. Una de cada 20 filas repite la cédula de la anterior, que es
 * de otro líder: 5.000 repetidas, de las que 1.000 están descartadas, así que quedan 4.000 cruces.
 *
 * @param  Collection<int, Usuario>  $lideres
 */
function cienMilReferidos(Collection $lideres, Puesto $puesto, Barrio $barrio): void
{
    $ids = '{'.$lideres->pluck('id')->implode(',').'}';

    DB::statement(<<<'SQL'
        insert into referidos (nombre_completo, cedula, telefono, municipio_id, puesto_id, mesa, barrio_id, lider_id, registrado_por, autorizacion_datos, estado)
        select (array['Ana','Beto','Carla','Diego','Elena','Fabio','Gloria','Hugo','Inés','Jorge','Karen','Luis','María','Nelson','Olga','Pedro','Rosa','Sergio','Tania','Víctor'])[g % 20 + 1]
               || ' ' || (array['López','Ruiz','Díaz','Gómez','Pérez','Rojas','Vega','Gil','Castro','Muñoz','Ortiz','Silva','Reyes','Mora','Vargas','Herrera','Medina','Cruz','Ríos','Sáenz','Peña','Rincón','Parra','Suárez','Mejía','Acosta','Duarte','Niño','Ibáñez','Zapata'])[g / 20 % 30 + 1]
               || ' ' || (array['Arango','Bernal','Cuervo','Delgado','Escobar','Franco','Guerrero','Hoyos','Jaramillo','Londoño','Montoya','Naranjo','Osorio','Patiño','Quintero','Restrepo','Salazar','Toro','Uribe','Valencia','Zuluaga','Álvarez','Ospina','Cárdenas','Bedoya'])[g / 600 % 25 + 1], (1000000 + case when g % 20 = 0 then g - 1 else g end)::text, '300' || lpad(g::text, 7, '0'),
               ?, ?, case when g % 7 = 0 then null else (g % 30 + 1)::text end, ?,
               (?::bigint[])[g % ? + 1], (?::bigint[])[g % ? + 1], true, case when g % 50 = 0 then 'descartado' else 'activo' end
        from generate_series(1, 100000) as g
        SQL, [sanMartin()->id, $puesto->id, $barrio->id, $ids, $lideres->count(), $ids, $lideres->count()]);
    DB::statement('analyze referidos');
}

/**
 * C-001 con L-001 y L-002, C-002 con L-003, L-004 sin coordinador. La cédula 100 la tienen
 * activa L-001, L-002 y L-003 (y descartada L-004): es el único cruce.
 *
 * @return array<string, Usuario>
 */
function escenarioCruces(): array
{
    $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
    $c1 = Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Díaz']);
    $c2 = Usuario::factory()->coordinador()->create(['codigo' => 'C-002', 'nombre' => 'Ciro Vega']);
    $l1 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-001', 'nombre' => 'Ana Pérez']);
    $l2 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-002', 'nombre' => 'Beto Ruiz']);
    $l3 = Usuario::factory()->lider($c2)->create(['codigo' => 'L-003', 'nombre' => 'Lina Gil']);
    $l4 = Usuario::factory()->lider()->create(['codigo' => 'L-004', 'nombre' => 'Raúl Mora']);

    foreach ([$l1, $l2, $l3] as $i => $lider) {
        Referido::factory()->de($lider)->create(['cedula' => '100', 'nombre_completo' => 'María López', 'creado_en' => now()->subDays(3 - $i)]);
    }
    Referido::factory()->de($l4)->descartado()->create(['cedula' => '100']);

    // Sin cruce: la otra fila está descartada, o solo la tiene un líder.
    Referido::factory()->de($l1)->create(['cedula' => '200']);
    Referido::factory()->de($l2)->descartado()->create(['cedula' => '200']);
    Referido::factory()->de($l1)->create(['cedula' => '300']);

    return compact('admin', 'c1', 'c2', 'l1', 'l2', 'l3', 'l4');
}
