<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// doc 04 §2 y §6: restricciones que el legado resolvía con SQLite y aquí con PostgreSQL.

function insertarMunicipio(string $nombre = 'San Martín'): int
{
    return (int) DB::table('municipios')->insertGetId(['departamento' => 'Meta', 'nombre' => $nombre]);
}

/**
 * @param  array<string, mixed>  $datos
 */
function insertarUsuario(string $codigo, array $datos = []): int
{
    return (int) DB::table('usuarios')->insertGetId([
        'codigo' => $codigo,
        'nombre' => "Usuario {$codigo}",
        'usuario' => $codigo,
        'password' => 'x',
        'rol' => 'lider',
        ...$datos,
    ]);
}

/**
 * @param  array<string, mixed>  $datos
 */
function insertarLista(string $tipo, string $nombre, array $datos = []): int
{
    return (int) DB::table('listas')->insertGetId(['tipo' => $tipo, 'nombre' => $nombre, ...$datos]);
}

/**
 * @param  array<string, mixed>  $datos
 */
function insertarReferido(int $liderId, string $cedula, array $datos = []): int
{
    $municipio = DB::table('municipios')->value('id') ?? insertarMunicipio();
    $barrio = DB::table('listas')->where('tipo', 'barrio')->value('id') ?? insertarLista('barrio', 'Centro');

    return (int) DB::table('referidos')->insertGetId([
        'nombre_completo' => 'María Fernanda López',
        'cedula' => $cedula,
        'telefono' => '3105551234',
        'municipio_id' => $municipio,
        'puesto_texto' => 'Colegio',
        'barrio_id' => $barrio,
        'lider_id' => $liderId,
        'registrado_por' => $liderId,
        ...$datos,
    ]);
}

it('impide dos referidos activos con la misma cédula para el mismo líder', function () {
    $lider = insertarUsuario('L-001');
    insertarReferido($lider, '1122334455');

    expect(fn () => insertarReferido($lider, '1122334455'))->toThrow(QueryException::class);
});

it('permite un descartado y un activo con la misma cédula del mismo líder', function () {
    $lider = insertarUsuario('L-001');
    insertarReferido($lider, '1122334455', ['estado' => 'descartado']);
    insertarReferido($lider, '1122334455');

    expect(DB::table('referidos')->count())->toBe(2);
});

it('permite la misma cédula activa con líderes distintos (duplicado)', function () {
    insertarReferido(insertarUsuario('L-001'), '1122334455');
    insertarReferido(insertarUsuario('L-002'), '1122334455');

    expect(DB::table('referidos')->count())->toBe(2);
});

it('exige puesto de lista o puesto escrito en el referido', function () {
    $lider = insertarUsuario('L-001');

    expect(fn () => insertarReferido($lider, '123', ['puesto_texto' => null]))->toThrow(QueryException::class);
});

it('solo acepta estados activo o descartado', function () {
    $lider = insertarUsuario('L-001');

    expect(fn () => insertarReferido($lider, '123', ['estado' => 'borrado']))->toThrow(QueryException::class);
});

it('trata código y usuario sin distinguir mayúsculas', function (string $campo) {
    insertarUsuario('L-001');

    expect(fn () => insertarUsuario('L-009', [$campo => 'l-001']))->toThrow(QueryException::class);
})->with(['codigo', 'usuario']);

it('solo acepta los cuatro roles', function () {
    expect(fn () => insertarUsuario('X-001', ['rol' => 'invitado']))->toThrow(QueryException::class);
});

it('permite varias fichas sin cédula pero no dos con la misma', function () {
    insertarUsuario('L-001');
    insertarUsuario('L-002');
    insertarUsuario('L-003', ['cedula' => '123456']);

    expect(fn () => insertarUsuario('L-004', ['cedula' => '123456']))->toThrow(QueryException::class);
});

it('no repite nombres de lista del mismo tipo y municipio', function () {
    insertarLista('barrio', 'Centro');

    expect(fn () => insertarLista('barrio', 'Centro'))->toThrow(QueryException::class);
});

it('permite el mismo puesto en municipios distintos y el mismo nombre en tipos distintos', function () {
    insertarLista('puesto', 'Coliseo', ['municipio_id' => insertarMunicipio('San Martín')]);
    insertarLista('puesto', 'Coliseo', ['municipio_id' => insertarMunicipio('Granada')]);
    insertarLista('barrio', 'Coliseo');

    expect(DB::table('listas')->count())->toBe(3);
});

it('limita las mesas de un puesto entre 1 y 500', function (int $mesas) {
    expect(fn () => insertarLista('puesto', 'Coliseo', ['mesas' => $mesas]))->toThrow(QueryException::class);
})->with([0, 501]);

it('deja al líder sin coordinador si se borra el coordinador', function () {
    $coordinador = insertarUsuario('C-001', ['rol' => 'coordinador']);
    $lider = insertarUsuario('L-001', ['coordinador_id' => $coordinador]);

    DB::table('usuarios')->where('id', $coordinador)->delete();

    expect(DB::table('usuarios')->where('id', $lider)->value('coordinador_id'))->toBeNull();
});
