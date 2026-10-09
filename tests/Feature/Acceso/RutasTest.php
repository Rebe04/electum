<?php

declare(strict_types=1);

use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

// doc 05 §1 "Regla de oro": toda ruta autenticada declara roles (default deny).
const RUTAS_DE_TODOS = ['logout', 'clave.edit', 'clave.update', 'inicio', 'cuenta', 'candidatos.index'];
const RUTAS_DEL_TESTIGO = ['mesas.index', 'mesas.datos', 'mesas.show', 'reportes.store'];

/** @return Collection<int, Ruta> */
function rutasAutenticadas(): Collection
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (Ruta $r) => in_array('auth', $r->gatherMiddleware(), true))
        ->values();
}

/** @return list<string>|null */
function rolesDe(Ruta $ruta): ?array
{
    foreach ($ruta->gatherMiddleware() as $m) {
        if (is_string($m) && str_starts_with($m, 'rol:')) {
            return explode(',', substr($m, 4));
        }
    }

    return null;
}

it('toda ruta autenticada declara roles o es común a todos', function () {
    $sinRoles = rutasAutenticadas()
        ->filter(fn (Ruta $r) => rolesDe($r) === null && ! in_array($r->getName(), RUTAS_DE_TODOS, true))
        ->map(fn (Ruta $r) => implode('|', $r->methods()).' /'.$r->uri())
        ->values()->all();

    expect($sinRoles)->toBe([]);
});

it('el testigo solo entra a sus rutas (RN-16)', function () {
    $abiertas = rutasAutenticadas()
        ->filter(fn (Ruta $r) => in_array('testigo', rolesDe($r) ?? [], true))
        ->reject(fn (Ruta $r) => in_array($r->getName(), RUTAS_DEL_TESTIGO, true))
        ->map(fn (Ruta $r) => '/'.$r->uri())
        ->values()->all();

    expect($abiertas)->toBe([]);
});

it('las rutas comunes no se bloquean por rol', function () {
    $conRol = rutasAutenticadas()
        ->filter(fn (Ruta $r) => in_array($r->getName(), RUTAS_DE_TODOS, true) && rolesDe($r) !== null)
        ->map(fn (Ruta $r) => (string) $r->getName())
        ->values()->all();

    expect($conRol)->toBe([]);
});
