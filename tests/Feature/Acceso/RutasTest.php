<?php

declare(strict_types=1);

use App\Models\Usuario;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\freezeTime;
use function Pest\Laravel\getJson;

// doc 05 §1 "Regla de oro": toda ruta exige autenticación y una capacidad (default deny).

/** Rutas comunes a todo usuario autenticado: no declaran `can:`. */
const RUTAS_DE_TODOS = ['logout', 'clave.edit', 'clave.update', 'inicio', 'cuenta', 'ayuda'];

/** Rutas que sirven aun con contraseña temporal (cambiarla o salir). */
const RUTAS_CON_CLAVE_TEMPORAL = ['logout', 'clave.edit', 'clave.update'];

/**
 * Rutas públicas (por nombre o, si no tienen, por URI). No se amplía sin cambiar antes la spec.
 */
const RUTAS_PUBLICAS = [
    'login',                   // formulario de ingreso (guest)
    'login.store',             // envío del ingreso (guest, con límite por IP)
    'up',                      // health check de Laravel (URI; sin nombre)
    'manifest',                // manifest de la PWA (RF-SIS-04): el navegador lo pide para instalar la app
    '_inertia/devtools/entries',       // paquete de desarrollo Inertia DevTools (URI; protegido por su middleware Authorize)
    '_inertia/devtools/entries/{id}',
];

/** @return list<string> */
function middlewareDe(Ruta $ruta): array
{
    return array_values(array_filter($ruta->gatherMiddleware(), is_string(...)));
}

function esAutenticada(Ruta $ruta): bool
{
    foreach (middlewareDe($ruta) as $m) {
        if ($m === 'auth' || str_starts_with($m, 'auth:') || $m === Authenticate::class || str_starts_with($m, Authenticate::class.':')) {
            return true;
        }
    }

    return false;
}

function esPublica(Ruta $ruta): bool
{
    return in_array($ruta->getName(), RUTAS_PUBLICAS, true) || in_array($ruta->uri(), RUTAS_PUBLICAS, true);
}

/** @return Collection<int, Ruta> */
function rutasNoPublicas(): Collection
{
    return collect(Route::getRoutes()->getRoutes())->reject(fn (Ruta $r) => esPublica($r))->values();
}

/** @return list<string> */
function gatesDeclarados(Ruta $ruta): array
{
    $gates = [];

    // `can:habilidad` es un Gate; `can:habilidad,modelo` es una Policy sobre el modelo de la ruta.
    foreach (middlewareDe($ruta) as $m) {
        if (str_starts_with($m, 'can:') && ! str_contains($m, ',')) {
            $gates[] = substr($m, 4);
        }
    }

    return $gates;
}

function descripcion(Ruta $r): string
{
    return implode('|', $r->methods()).' /'.$r->uri();
}

/** @return array<int, string> */
function rutasSinAutenticacion(): array
{
    return rutasNoPublicas()->reject(fn (Ruta $r) => esAutenticada($r))->map(descripcion(...))->values()->all();
}

/**
 * Autenticada que ni es común a todos ni declara `can:`.
 *
 * @return array<int, string>
 */
function rutasSinCapacidad(): array
{
    return rutasNoPublicas()
        ->filter(fn (Ruta $r) => esAutenticada($r)
            && gatesDeclarados($r) === []
            && ! in_array($r->getName(), RUTAS_DE_TODOS, true))
        ->map(descripcion(...))->values()->all();
}

/** @return array<int, string> */
function rutasSinBloqueoDeClaveTemporal(): array
{
    return rutasNoPublicas()
        ->filter(fn (Ruta $r) => esAutenticada($r)
            && ! in_array($r->getName(), RUTAS_CON_CLAVE_TEMPORAL, true)
            && ! in_array('clave.cambiada', middlewareDe($r), true))
        ->map(descripcion(...))->values()->all();
}

/** @return array<int, string> */
function rutasSinLimiteDeSesion(): array
{
    return rutasNoPublicas()
        ->filter(fn (Ruta $r) => esAutenticada($r) && ! in_array('limite.sesion', middlewareDe($r), true))
        ->map(descripcion(...))->values()->all();
}

/** @return array<int, string> */
function rutasConCapacidadAntesDeClaveCambiada(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(function (Ruta $r) {
            $middleware = middlewareDe($r);
            $clave = array_search('clave.cambiada', $middleware, true);

            if ($clave === false) {
                return false;
            }

            foreach ($middleware as $i => $m) {
                if (str_starts_with($m, 'can:') && $i < $clave) {
                    return true;
                }
            }

            return false;
        })
        ->map(descripcion(...))->values()->all();
}

it('toda ruta no pública exige autenticación', function () {
    expect(rutasSinAutenticacion())->toBe([]);
});

it('toda ruta autenticada cierra la sesión si la contraseña cambió (auth.session)', function () {
    app(HttpKernel::class); // el kernel HTTP registra los grupos de middleware en el router

    $sinAuthSession = rutasNoPublicas()
        ->filter(fn (Ruta $r) => esAutenticada($r)
            && ! in_array(AuthenticateSession::class, Route::gatherRouteMiddleware($r), true))
        ->map(descripcion(...))->values()->all();

    expect($sinAuthSession)->toBe([]);
});

it('toda ruta autenticada aplica el máximo de días de la sesión (limite.sesion, RF-AUT-02)', function () {
    expect(rutasSinLimiteDeSesion())->toBe([]);
});

it('toda ruta autenticada declara can: o es común a todos', function () {
    expect(rutasSinCapacidad())->toBe([]);
});

it('las rutas comunes no declaran can:', function () {
    $conGate = rutasNoPublicas()
        ->filter(fn (Ruta $r) => in_array($r->getName(), RUTAS_DE_TODOS, true) && gatesDeclarados($r) !== [])
        ->map(descripcion(...))->values()->all();

    expect($conGate)->toBe([]);
});

it('los gates declarados existen', function () {
    $invalidos = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn (Ruta $r) => gatesDeclarados($r))
        ->reject(fn (string $g) => Gate::has($g))
        ->unique()->values()->all();

    expect($invalidos)->toBe([]);
});

it('toda ruta autenticada bloquea la clave temporal salvo cambiarla o salir (RF-AUT-04)', function () {
    expect(rutasSinBloqueoDeClaveTemporal())->toBe([]);
});

it('revisa la clave temporal antes que la capacidad (RF-AUT-04)', function () {
    expect(rutasConCapacidadAntesDeClaveCambiada())->toBe([]);
});

it('detecta una ruta sin autenticación', function () {
    Route::get('/_x', fn () => 'x')->middleware('web');

    expect(rutasSinAutenticacion())->toContain('GET|HEAD /_x');
});

it('detecta una ruta autenticada sin can:, con auth:web o Authenticate::class', function () {
    Route::get('/_y', fn () => 'y')->middleware(['web', 'auth:web']);
    Route::get('/_z', fn () => 'z')->middleware(['web', Authenticate::class]);

    expect(rutasSinCapacidad())->toContain('GET|HEAD /_y')->toContain('GET|HEAD /_z');
});

it('detecta una ruta autenticada sin clave.cambiada', function () {
    Route::get('/_v', fn () => 'v')->middleware(['web', 'auth', 'limite.sesion', 'can:administrar']);

    expect(rutasSinBloqueoDeClaveTemporal())->toContain('GET|HEAD /_v');
});

it('detecta una ruta autenticada sin limite.sesion', function () {
    Route::get('/_s', fn () => 's')->middleware(['web', 'auth', 'clave.cambiada', 'can:administrar']);
    Route::get('/_r', fn () => 'r')->middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada', 'can:administrar']);

    $reportadas = rutasSinLimiteDeSesion();

    expect($reportadas)->toContain('GET|HEAD /_s')
        ->and(in_array('GET|HEAD /_r', $reportadas, true))->toBeFalse();
});

it('detecta una ruta que revisa can: antes que la clave temporal', function () {
    Route::get('/_u', fn () => 'u')->middleware(['web', 'auth', 'limite.sesion', 'can:administrar', 'clave.cambiada']);
    Route::get('/_t', fn () => 't')->middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada', 'can:administrar']);

    $reportadas = rutasConCapacidadAntesDeClaveCambiada();

    expect($reportadas)->toContain('GET|HEAD /_u')
        ->and(in_array('GET|HEAD /_t', $reportadas, true))->toBeFalse();
});

it('detecta un gate inexistente', function () {
    Route::get('/_g', fn () => 'g')->middleware(['web', 'auth', 'can:inventado']);

    $invalidos = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn (Ruta $r) => gatesDeclarados($r))
        ->reject(fn (string $g) => Gate::has($g))->all();

    expect($invalidos)->toContain('inventado');
});

describe('Prioridad de middleware: la sesión y la clave temporal antes que los modelos de la URL', function () {
    beforeEach(function () {
        Route::middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada'])
            ->get('/_prueba/usuarios/{usuario}', fn (Usuario $usuario) => $usuario->nombre);
    });

    it('con contraseña temporal un id inexistente va a cambiar la contraseña, no a 404 (RF-AUT-04)', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create())
            ->get('/_prueba/usuarios/999999')
            ->assertRedirect(route('clave.edit'));
    });

    it('con contraseña temporal un envío Inertia (PUT) con id inexistente va a cambiar la contraseña con 303', function () {
        Route::middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada'])
            ->put('/_prueba/usuarios/{usuario}', fn (Usuario $usuario) => $usuario->nombre);

        ingresarComo(Usuario::factory()->conClaveTemporal()->create())
            ->withHeaders(cabecerasInertia())
            ->put('/_prueba/usuarios/999999')
            ->assertStatus(303)
            ->assertRedirect(route('clave.edit'));
    });

    it('con contraseña temporal en JSON responde 403 "Debe cambiar su contraseña.", no 404', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create());

        getJson('/_prueba/usuarios/999999')
            ->assertForbidden()
            ->assertJsonPath('message', 'Debe cambiar su contraseña.');
    });

    it('con la sesión de más de 3 días un id inexistente va al ingreso, no a 404 (RF-AUT-02)', function () {
        freezeTime();

        ingresarComo(Usuario::factory()->create())
            ->withSession(['login_en' => now()->subDays(3)->subSecond()->getTimestamp()])
            ->get('/_prueba/usuarios/999999')
            ->assertRedirect(route('login'));
    });

    it('con todo en regla un id inexistente sí responde 404', function () {
        ingresarComo(Usuario::factory()->create())->get('/_prueba/usuarios/999999')->assertNotFound();
    });
});
