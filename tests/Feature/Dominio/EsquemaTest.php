<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// doc 04 §2 y §6: restricciones de integridad que resuelve PostgreSQL.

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
function insertarPuesto(string $nombre, array $datos = []): int
{
    return (int) DB::table('puestos')->insertGetId(['nombre' => $nombre, ...$datos]);
}

function insertarBarrio(string $nombre): int
{
    return (int) DB::table('barrios')->insertGetId(['nombre' => $nombre]);
}

function insertarResponsabilidad(string $nombre): int
{
    return (int) DB::table('responsabilidades')->insertGetId(['nombre' => $nombre]);
}

/**
 * @param  array<string, mixed>  $datos
 */
function insertarReferido(int $liderId, string $cedula, array $datos = []): int
{
    $municipio = DB::table('municipios')->value('id') ?? insertarMunicipio();
    $barrio = DB::table('barrios')->value('id') ?? insertarBarrio('Centro');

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

/**
 * @param  array<string, mixed>  $datos
 */
function insertarTestigo(array $datos = []): int
{
    $registradoPor = DB::table('usuarios')->value('id') ?? insertarUsuario('C-001', ['rol' => 'coordinador']);

    return (int) DB::table('testigos')->insertGetId([
        'nombre_completo' => 'Pedro Gómez',
        'cedula' => '99887766',
        'telefono' => '3105551234',
        'puesto_id' => array_key_exists('puesto_id', $datos) ? $datos['puesto_id'] : insertarPuesto('Colegio'),
        'responsabilidad_id' => array_key_exists('responsabilidad_id', $datos) ? $datos['responsabilidad_id'] : insertarResponsabilidad('Testigo de mesa'),
        'registrado_por' => $registradoPor,
        ...$datos,
    ]);
}

/** Id que existió en la tabla y ya no existe (la secuencia no lo reutiliza). */
function idBorrado(string $tabla, int $id): int
{
    DB::table($tabla)->where('id', $id)->delete();

    return $id;
}

/** SQLSTATE de la excepción que lanza la inserción, o null si no falla. */
function sqlstate(callable $insercion): ?string
{
    try {
        $insercion();
    } catch (QueryException $e) {
        return (string) $e->getCode();
    }

    return null;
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

it('una mesa vacía no se guarda: "sin mesa" es siempre NULL', function (string $mesa) {
    $lider = insertarUsuario('L-001');

    expect(fn () => insertarReferido($lider, '123', ['mesa' => $mesa]))->toThrow(QueryException::class);
})->with(['vacía' => [''], 'solo espacios' => ['   ']]);

it('solo acepta estados activo o descartado', function () {
    $lider = insertarUsuario('L-001');

    expect(fn () => insertarReferido($lider, '123', ['estado' => 'borrado']))->toThrow(QueryException::class);
});

it('trata código y usuario sin distinguir mayúsculas', function (string $campo) {
    insertarUsuario('L-001');

    expect(fn () => insertarUsuario('L-009', [$campo => 'l-001']))->toThrow(QueryException::class);
})->with(['codigo', 'usuario']);

it('solo acepta los cinco roles', function () {
    expect(fn () => insertarUsuario('X-001', ['rol' => 'invitado']))->toThrow(QueryException::class);
});

it('acepta el rol encuestador (RF-USU-03)', function () {
    insertarUsuario('E-001', ['rol' => 'encuestador']);

    expect(DB::table('usuarios')->where('codigo', 'E-001')->value('rol'))->toBe('encuestador');
});

it('permite varias fichas sin cédula pero no dos con la misma', function () {
    insertarUsuario('L-001');
    insertarUsuario('L-002');
    insertarUsuario('L-003', ['cedula' => '123456']);

    expect(fn () => insertarUsuario('L-004', ['cedula' => '123456']))->toThrow(QueryException::class);
});

it('crea los catálogos como tablas propias y ya no existe listas', function () {
    expect(Schema::hasTable('puestos'))->toBeTrue()
        ->and(Schema::hasTable('barrios'))->toBeTrue()
        ->and(Schema::hasTable('responsabilidades'))->toBeTrue()
        ->and(Schema::hasTable('listas'))->toBeFalse();
});

it('guarda las mesas del testigo como jsonb', function () {
    expect(Schema::getColumnType('testigos', 'mesas'))->toBe('jsonb');
});

it('no repite barrios ni responsabilidades sin distinguir mayúsculas', function (string $tabla) {
    DB::table($tabla)->insert(['nombre' => 'Centro']);

    expect(fn () => DB::table($tabla)->insert(['nombre' => 'CENTRO']))
        ->toThrow(UniqueConstraintViolationException::class);
})->with(['barrios', 'responsabilidades']);

it('no repite puestos del mismo municipio sin distinguir mayúsculas', function () {
    $municipio = insertarMunicipio();
    insertarPuesto('Centro', ['municipio_id' => $municipio]);

    expect(fn () => insertarPuesto('centro', ['municipio_id' => $municipio]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('no repite puestos sin municipio (nulls not distinct)', function () {
    insertarPuesto('Centro');

    expect(fn () => insertarPuesto('centro'))->toThrow(UniqueConstraintViolationException::class);
});

it('permite el mismo puesto en municipios distintos', function () {
    insertarPuesto('Coliseo', ['municipio_id' => insertarMunicipio('San Martín')]);
    insertarPuesto('Coliseo', ['municipio_id' => insertarMunicipio('Granada')]);

    expect(DB::table('puestos')->count())->toBe(2);
});

it('limita las mesas de un puesto entre 1 y 500', function (int $mesas) {
    expect(fn () => insertarPuesto('Coliseo', ['mesas' => $mesas]))->toThrow(QueryException::class);
})->with([0, 501]);

it('rechaza como barrio el id de una responsabilidad (clave foránea)', function () {
    $lider = insertarUsuario('L-001');
    $responsabilidad = insertarResponsabilidad('Testigo de mesa');
    // El id de la responsabilidad no debe existir también como barrio.
    DB::table('barrios')->where('id', $responsabilidad)->delete();

    expect(sqlstate(fn () => insertarReferido($lider, '123', ['barrio_id' => $responsabilidad])))->toBe('23503');
});

it('rechaza un testigo con un puesto que no existe (clave foránea)', function () {
    $puesto = idBorrado('puestos', insertarPuesto('Colegio'));

    expect(sqlstate(fn () => insertarTestigo(['puesto_id' => $puesto])))->toBe('23503');
});

it('rechaza un testigo con una responsabilidad que no existe (clave foránea)', function () {
    $responsabilidad = idBorrado('responsabilidades', insertarResponsabilidad('Testigo de mesa'));

    expect(sqlstate(fn () => insertarTestigo(['responsabilidad_id' => $responsabilidad])))->toBe('23503');
});

it('rechaza un reporte de mesa con un puesto que no existe (clave foránea)', function () {
    $testigo = insertarTestigo();
    $puesto = idBorrado('puestos', insertarPuesto('Escuela'));

    expect(sqlstate(fn () => DB::table('reportes_mesa')->insert([
        'testigo_id' => $testigo,
        'puesto_id' => $puesto,
        'mesa' => 1,
        'votos_urna' => 0,
        'foto' => 'x.jpg',
        'enviado_por' => DB::table('usuarios')->value('id'),
    ])))->toBe('23503');
});

it('deja al líder sin coordinador si se borra el coordinador', function () {
    $coordinador = insertarUsuario('C-001', ['rol' => 'coordinador']);
    $lider = insertarUsuario('L-001', ['coordinador_id' => $coordinador]);

    DB::table('usuarios')->where('id', $coordinador)->delete();

    expect(DB::table('usuarios')->where('id', $lider)->value('coordinador_id'))->toBeNull();
});

it('no guarda el bloqueo de la cuenta en la tabla de usuarios (lo lleva el limitador)', function () {
    expect(Schema::hasColumn('usuarios', 'intentos_fallidos'))->toBeFalse()
        ->and(Schema::hasColumn('usuarios', 'bloqueado_hasta'))->toBeFalse();
});
