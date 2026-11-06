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

function insertarBarrio(string $nombre, ?int $municipio = null): int
{
    return (int) DB::table('barrios')->insertGetId([
        'nombre' => $nombre,
        'municipio_id' => $municipio ?? DB::table('municipios')->value('id') ?? insertarMunicipio(),
    ]);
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

it('no repite responsabilidades sin distinguir mayúsculas', function () {
    DB::table('responsabilidades')->insert(['nombre' => 'Centro']);

    expect(fn () => DB::table('responsabilidades')->insert(['nombre' => 'CENTRO']))
        ->toThrow(UniqueConstraintViolationException::class);
});

describe('RF-LIS-01: barrios por municipio', function () {
    it('no repite barrios del mismo municipio sin distinguir mayúsculas', function () {
        $municipio = insertarMunicipio();
        insertarBarrio('Centro', $municipio);

        expect(fn () => insertarBarrio('CENTRO', $municipio))->toThrow(UniqueConstraintViolationException::class);
    });

    it('permite el mismo barrio en municipios distintos', function () {
        insertarBarrio('Centro', insertarMunicipio('San Martín'));
        insertarBarrio('Centro', insertarMunicipio('Granada'));

        expect(DB::table('barrios')->count())->toBe(2);
    });

    it('exige el municipio del barrio', function () {
        expect(sqlstate(fn () => DB::table('barrios')->insert(['nombre' => 'Centro'])))->toBe('23502');
    });

    it('un referido lleva barrio de la lista o escrito a mano, nunca ninguno', function () {
        $lider = insertarUsuario('L-001');

        insertarReferido($lider, '100', ['barrio_id' => null, 'barrio_texto' => 'El Bosque']);

        expect(sqlstate(fn () => insertarReferido($lider, '200', ['barrio_id' => null, 'barrio_texto' => null])))->toBe('23514');
    });
});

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

/** @param  array<string, mixed>  $datos */
function insertarConsulta(array $datos = []): int
{
    return (int) DB::table('consultas')->insertGetId([
        'nombre' => 'Sondeo octubre',
        'creada_por' => DB::table('usuarios')->value('id') ?? insertarUsuario('A-001', ['rol' => 'admin']),
        ...$datos,
    ]);
}

/** @param  array<string, mixed>  $datos */
function insertarRespuesta(int $consulta, array $datos = []): int
{
    return (int) DB::table('consulta_respuestas')->insertGetId([
        'consulta_id' => $consulta,
        'encuestador_id' => DB::table('usuarios')->where('rol', 'encuestador')->value('id') ?? insertarUsuario('E-001', ['rol' => 'encuestador']),
        'barrio_id' => DB::table('barrios')->value('id') ?? insertarBarrio('Centro'),
        'firma' => md5('1|2'),
        'cliente_id' => fake()->uuid(),
        'capturada_en' => now(),
        'recibida_en' => now(),
        ...$datos,
    ]);
}

describe('doc 04 §2.12–2.14 Consultas', function () {
    it('crea la consulta abierta, con creada_en', function () {
        $consulta = DB::table('consultas')->where('id', insertarConsulta());

        expect($consulta->value('estado'))->toBe('abierta')
            ->and($consulta->value('creada_en'))->not->toBeNull()
            ->and($consulta->value('cerrada_en'))->toBeNull();
    });

    it('solo acepta los estados abierta o cerrada', function () {
        expect(sqlstate(fn () => insertarConsulta(['estado' => 'borrador'])))->toBe('23514');
    });

    it('limita la meta de una asignación entre 0 y 5.000', function (int $meta) {
        $consulta = insertarConsulta();

        expect(sqlstate(fn () => DB::table('consulta_asignaciones')->insert([
            'consulta_id' => $consulta,
            'encuestador_id' => insertarUsuario('E-001', ['rol' => 'encuestador']),
            'barrio_id' => insertarBarrio('Centro'),
            'meta' => $meta,
        ])))->toBe('23514');
    })->with([-1, 5001]);

    it('no repite el par encuestador–barrio en una consulta (clave compuesta)', function () {
        $fila = [
            'consulta_id' => insertarConsulta(),
            'encuestador_id' => insertarUsuario('E-001', ['rol' => 'encuestador']),
            'barrio_id' => insertarBarrio('Centro'),
        ];
        DB::table('consulta_asignaciones')->insert($fila);

        expect(fn () => DB::table('consulta_asignaciones')->insert([...$fila, 'meta' => 10]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('borrar una consulta sin respuestas borra sus asignaciones', function () {
        $consulta = insertarConsulta();
        DB::table('consulta_asignaciones')->insert([
            'consulta_id' => $consulta,
            'encuestador_id' => insertarUsuario('E-001', ['rol' => 'encuestador']),
            'barrio_id' => insertarBarrio('Centro'),
        ]);

        DB::table('consultas')->where('id', $consulta)->delete();

        expect(DB::table('consulta_asignaciones')->count())->toBe(0);
    });

    it('no borra una consulta con respuestas (clave foránea)', function () {
        $consulta = insertarConsulta();
        insertarRespuesta($consulta);

        expect(sqlstate(fn () => DB::table('consultas')->where('id', $consulta)->delete()))->toBe('23503');
    });

    it('una consulta tiene una sola pregunta principal', function () {
        $consulta = insertarConsulta();
        DB::table('consulta_preguntas')->insert(['consulta_id' => $consulta, 'orden' => 0, 'texto' => 'A', 'principal' => true]);

        expect(fn () => DB::table('consulta_preguntas')->insert(['consulta_id' => $consulta, 'orden' => 1, 'texto' => 'B', 'principal' => true]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('una pregunta tiene una sola opción de la campaña', function () {
        $pregunta = DB::table('consulta_preguntas')->insertGetId(['consulta_id' => insertarConsulta(), 'orden' => 0, 'texto' => 'A']);
        DB::table('consulta_opciones')->insert(['pregunta_id' => $pregunta, 'orden' => 0, 'texto' => 'Sí', 'de_la_campana' => true]);

        expect(fn () => DB::table('consulta_opciones')->insert(['pregunta_id' => $pregunta, 'orden' => 1, 'texto' => 'No', 'de_la_campana' => true]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('no borra una opción con respuestas (clave foránea)', function () {
        $consulta = insertarConsulta();
        $pregunta = DB::table('consulta_preguntas')->insertGetId(['consulta_id' => $consulta, 'orden' => 0, 'texto' => 'A']);
        $opcion = DB::table('consulta_opciones')->insertGetId(['pregunta_id' => $pregunta, 'orden' => 0, 'texto' => 'Sí']);
        DB::table('consulta_respuesta_valores')->insert(['respuesta_id' => insertarRespuesta($consulta), 'pregunta_id' => $pregunta, 'opcion_id' => $opcion]);

        expect(sqlstate(fn () => DB::table('consulta_opciones')->where('id', $opcion)->delete()))->toBe('23503');
    });

    it('una respuesta por revisar solo tiene los estados conocidos', function () {
        expect(sqlstate(fn () => DB::table('consulta_revisiones')->insert([
            'consulta_id' => insertarConsulta(), 'encuestador_id' => insertarUsuario('E-002', ['rol' => 'encuestador']), 'respuestas' => '{}', 'motivo' => 'x',
            'cliente_id' => fake()->uuid(), 'capturada_en' => now(), 'recibida_en' => now(), 'estado' => 'otro',
        ])))->toBe('23514');
    });

    it('no repite el cliente_id de una respuesta (idempotencia)', function () {
        $consulta = insertarConsulta();
        insertarRespuesta($consulta, ['cliente_id' => 'abc-12345']);

        expect(fn () => insertarRespuesta($consulta, ['cliente_id' => 'abc-12345']))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('no anula una respuesta sin motivo', function () {
        expect(sqlstate(fn () => insertarRespuesta(insertarConsulta(), ['anulada' => true])))->toBe('23514');
    });

    it('anula una respuesta con su motivo', function () {
        insertarRespuesta(insertarConsulta(), ['anulada' => true, 'motivo_anulacion' => 'Inventadas']);

        expect(DB::table('consulta_respuestas')->where('anulada', true)->count())->toBe(1);
    });

    it('la respuesta no tiene ningún campo de datos personales (RN-19)', function () {
        expect(Schema::getColumnListing('consulta_respuestas'))->toEqualCanonicalizing([
            'id', 'consulta_id', 'encuestador_id', 'barrio_id', 'firma', 'cliente_id', 'capturada_en', 'recibida_en', 'anulada', 'motivo_anulacion', 'anulada_por',
        ])
            ->and(Schema::getColumnListing('consulta_revisiones'))->toEqualCanonicalizing([
                'id', 'consulta_id', 'encuestador_id', 'barrio_id', 'respuestas', 'motivo', 'cliente_id', 'capturada_en', 'recibida_en',
                'estado', 'motivo_descarte', 'revisada_por', 'revisada_en', 'respuesta_id',
            ]);
    });
});
