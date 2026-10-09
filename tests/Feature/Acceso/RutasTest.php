<?php

declare(strict_types=1);

use App\Enums\Rol;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

// doc 05 §1 "Regla de oro": toda ruta declara roles (default deny).
// La regla está invertida: lo que no es público, exige autenticación y rol.
const RUTAS_DE_TODOS = ['logout', 'clave.edit', 'clave.update', 'inicio', 'cuenta', 'candidatos.index'];
const RUTAS_DEL_TESTIGO = ['mesas.index', 'mesas.datos', 'mesas.show', 'reportes.store'];

/**
 * Rutas públicas (por nombre o, si no tienen, por URI). No se amplía sin cambiar antes la spec.
 */
const RUTAS_PUBLICAS = [
    'login',                   // formulario de ingreso (guest)
    'login.store',             // envío del ingreso (guest, con límite por IP)
    'up',                      // health check de Laravel (URI; sin nombre)
    '_inertia/devtools/entries',       // paquete de desarrollo Inertia DevTools (URI; protegido por su middleware Authorize)
    '_inertia/devtools/entries/{id}',
];

function esAutenticada(Ruta $ruta): bool
{
    foreach ($ruta->gatherMiddleware() as $m) {
        if (! is_string($m)) {
            continue;
        }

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

/**
 * Roles efectivos: Laravel ejecuta todos los `rol:` apilados, así que se intersectan.
 *
 * @return list<string>|null
 */
function rolesDe(Ruta $ruta): ?array
{
    $efectivos = null;

    foreach ($ruta->gatherMiddleware() as $m) {
        if (is_string($m) && str_starts_with($m, 'rol:')) {
            $roles = explode(',', substr($m, 4));
            $efectivos = $efectivos === null ? $roles : array_values(array_intersect($efectivos, $roles));
        }
    }

    return $efectivos;
}

/** @return list<string> */
function nombresDeRolesDeclarados(Ruta $ruta): array
{
    $nombres = [];

    foreach ($ruta->gatherMiddleware() as $m) {
        if (is_string($m) && str_starts_with($m, 'rol:')) {
            array_push($nombres, ...explode(',', substr($m, 4)));
        }
    }

    return $nombres;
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

/** @return array<int, string> */
function rutasSinRoles(): array
{
    return rutasNoPublicas()
        ->filter(fn (Ruta $r) => esAutenticada($r) && rolesDe($r) === null && ! in_array($r->getName(), RUTAS_DE_TODOS, true))
        ->map(descripcion(...))->values()->all();
}

const RUTAS_CON_CLAVE_TEMPORAL = ['logout', 'clave.edit', 'clave.update'];

/** @return array<int, string> */
function rutasSinBloqueoDeClaveTemporal(): array
{
    return rutasNoPublicas()
        ->filter(fn (Ruta $r) => esAutenticada($r)
            && ! in_array($r->getName(), RUTAS_CON_CLAVE_TEMPORAL, true)
            && ! in_array('clave.cambiada', $r->gatherMiddleware(), true))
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

it('toda ruta autenticada declara roles o es común a todos', function () {
    expect(rutasSinRoles())->toBe([]);
});

it('el testigo solo entra a sus rutas (RN-16)', function () {
    $abiertas = rutasNoPublicas()
        ->filter(fn (Ruta $r) => in_array('testigo', rolesDe($r) ?? [], true))
        ->reject(fn (Ruta $r) => in_array($r->getName(), RUTAS_DEL_TESTIGO, true))
        ->map(descripcion(...))
        ->values()->all();

    expect($abiertas)->toBe([]);
});

it('las rutas comunes no se bloquean por rol', function () {
    $conRol = rutasNoPublicas()
        ->filter(fn (Ruta $r) => in_array($r->getName(), RUTAS_DE_TODOS, true) && rolesDe($r) !== null)
        ->map(fn (Ruta $r) => (string) $r->getName())
        ->values()->all();

    expect($conRol)->toBe([]);
});

it('los roles declarados existen', function () {
    $validos = array_column(Rol::cases(), 'value');
    $invalidos = collect(Route::getRoutes()->getRoutes())
        ->flatMap(fn (Ruta $r) => nombresDeRolesDeclarados($r))
        ->reject(fn (string $n) => in_array($n, $validos, true))
        ->unique()->values()->all();

    expect($invalidos)->toBe([]);
});

it('detecta una ruta sin autenticación', function () {
    Route::get('/_x', fn () => 'x')->middleware('web');

    expect(rutasSinAutenticacion())->toContain('GET|HEAD /_x');
});

it('detecta una ruta autenticada sin rol, con auth:web o Authenticate::class', function () {
    Route::get('/_y', fn () => 'y')->middleware(['web', 'auth:web']);
    Route::get('/_z', fn () => 'z')->middleware(['web', Authenticate::class]);

    expect(rutasSinRoles())->toContain('GET|HEAD /_y')->toContain('GET|HEAD /_z');
});

it('intersecta los roles apilados', function () {
    Route::get('/_w', fn () => 'w')->middleware(['web', 'auth', 'rol:admin,testigo', 'rol:admin']);

    $ruta = collect(Route::getRoutes()->getRoutes())->first(fn (Ruta $r) => $r->uri() === '_w');

    expect(rolesDe($ruta))->toBe(['admin']);
});

it('toda ruta autenticada bloquea la clave temporal salvo cambiarla o salir (RF-AUT-04)', function () {
    expect(rutasSinBloqueoDeClaveTemporal())->toBe([]);
});

it('detecta una ruta autenticada sin clave.cambiada', function () {
    Route::get('/_v', fn () => 'v')->middleware(['web', 'auth', 'limite.sesion', 'rol:admin']);

    expect(rutasSinBloqueoDeClaveTemporal())->toContain('GET|HEAD /_v');
});

/** @return array<int, string> */
function rutasConRolAntesDeClaveCambiada(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(function (Ruta $r) {
            $middleware = array_values(array_filter($r->gatherMiddleware(), is_string(...)));
            $clave = array_search('clave.cambiada', $middleware, true);

            if ($clave === false) {
                return false;
            }

            foreach ($middleware as $i => $m) {
                if (str_starts_with($m, 'rol:') && $i < $clave) {
                    return true;
                }
            }

            return false;
        })
        ->map(descripcion(...))->values()->all();
}

it('revisa la clave temporal antes que el rol (RF-AUT-04)', function () {
    expect(rutasConRolAntesDeClaveCambiada())->toBe([]);
});

it('detecta una ruta que revisa el rol antes que la clave temporal', function () {
    Route::get('/_u', fn () => 'u')->middleware(['web', 'auth', 'limite.sesion', 'rol:admin', 'clave.cambiada']);
    Route::get('/_t', fn () => 't')->middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada', 'rol:admin']);

    $reportadas = rutasConRolAntesDeClaveCambiada();

    expect($reportadas)->toContain('GET|HEAD /_u')
        ->and(in_array('GET|HEAD /_t', $reportadas, true))->toBeFalse();
});
