<?php

declare(strict_types=1);

use App\Enums\EstadoConsulta;
use App\Models\Auditoria;
use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\ReporteMesa;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Escenario de visibilidad de doc 08 (T-020…T-024): C-001 con L-001 y L-002, C-002 con L-003.
 *
 * @return array<string, Usuario>
 */
function escenarioAlcance(): array
{
    $admin = Usuario::factory()->admin()->create();
    $c1 = Usuario::factory()->coordinador()->create();
    $c2 = Usuario::factory()->coordinador()->create();
    $l1 = Usuario::factory()->lider($c1)->create();
    $l2 = Usuario::factory()->lider($c1)->create();
    $l3 = Usuario::factory()->lider($c2)->create();

    Referido::factory()->count(2)->de($l1)->create();
    Referido::factory()->de($l2)->create();
    Referido::factory()->de($l3)->create();

    return compact('admin', 'c1', 'c2', 'l1', 'l2', 'l3');
}

it('limita los referidos visibles según el rol (RN-02)', function () {
    $u = escenarioAlcance();

    expect(Referido::query()->visiblePara($u['l1'])->count())->toBe(2)
        ->and(Referido::query()->visiblePara($u['l2'])->count())->toBe(1)
        ->and(Referido::query()->visiblePara($u['c1'])->count())->toBe(3)
        ->and(Referido::query()->visiblePara($u['c2'])->count())->toBe(1)
        ->and(Referido::query()->visiblePara($u['admin'])->count())->toBe(4);
});

it('limita los usuarios visibles según el rol (RN-03)', function () {
    $u = escenarioAlcance();

    expect(Usuario::query()->visiblePara($u['c1'])->pluck('id')->sort()->values()->all())
        ->toBe(collect([$u['c1']->id, $u['l1']->id, $u['l2']->id])->sort()->values()->all())
        ->and(Usuario::query()->visiblePara($u['l3'])->pluck('id')->all())->toBe([$u['l3']->id])
        ->and(Usuario::query()->visiblePara($u['admin'])->count())->toBe(6);
});

it('sabe si un usuario está en el alcance de otro (usuarioEnAlcance)', function () {
    $u = escenarioAlcance();

    expect($u['l1']->enAlcanceDe($u['c1']))->toBeTrue()
        ->and($u['l3']->enAlcanceDe($u['c1']))->toBeFalse()
        ->and($u['c1']->enAlcanceDe($u['c1']))->toBeTrue()
        ->and($u['l2']->enAlcanceDe($u['l1']))->toBeFalse()
        ->and($u['l3']->enAlcanceDe($u['admin']))->toBeTrue();
});

it('limita testigos y reportes al coordinador que los registró (RN-04)', function () {
    $admin = Usuario::factory()->admin()->create();
    $c1 = Usuario::factory()->coordinador()->create();
    $c2 = Usuario::factory()->coordinador()->create();
    $testigo = Testigo::factory()->conMesas([1])->registradoPor($c1)->create();
    Testigo::factory()->registradoPor($c2)->create();
    ReporteMesa::factory()->create(['testigo_id' => $testigo->id, 'puesto_id' => $testigo->puesto_id]);

    expect(Testigo::query()->visiblePara($c1)->pluck('id')->all())->toBe([$testigo->id])
        ->and(Testigo::query()->visiblePara($admin)->count())->toBe(2)
        ->and(ReporteMesa::query()->visiblePara($c1)->count())->toBe(1)
        ->and(ReporteMesa::query()->visiblePara($c2)->count())->toBe(0)
        ->and(ReporteMesa::query()->visiblePara($admin)->count())->toBe(1);
});

it('marca duplicados solo con otra persona activa de la misma cédula', function () {
    $l1 = Usuario::factory()->lider()->create();
    $l2 = Usuario::factory()->lider()->create();
    $a = Referido::factory()->de($l1)->create(['cedula' => '1122334455']);
    $b = Referido::factory()->de($l2)->create(['cedula' => '1122334455']);
    $descartado = Referido::factory()->de($l2)->descartado()->create(['cedula' => '999888']);
    Referido::factory()->de($l1)->create(['cedula' => '999888']);

    expect(Referido::query()->activos()->duplicados()->pluck('id')->sort()->values()->all())->toBe([$a->id, $b->id])
        // Un descartado cuya cédula sigue activa en otro registro cuenta como duplicado.
        ->and(Referido::query()->duplicados()->whereKey($descartado->id)->exists())->toBeTrue();
});

it('encuentra los registros sin mesa (la base no admite una mesa vacía)', function () {
    $lider = Usuario::factory()->lider()->create();
    Referido::factory()->de($lider)->sinMesa()->create();
    Referido::factory()->de($lider)->create(['mesa' => '12A']);

    expect(Referido::query()->sinMesa()->count())->toBe(1)
        ->and(Referido::query()->activos()->count())->toBe(2);
});

it('muestra el puesto de la lista o el escrito, y el municipio con su departamento', function () {
    $municipio = Municipio::factory()->create(['departamento' => 'Meta', 'nombre' => 'San Martín']);
    $puesto = Puesto::factory()->create(['municipio_id' => $municipio->id, 'nombre' => 'Coliseo Municipal']);
    $deLista = Referido::factory()->create(['municipio_id' => $municipio->id, 'puesto_id' => $puesto->id]);
    $escrito = Referido::factory()->conPuestoEscrito('Escuela La Vereda')->create(['municipio_id' => $municipio->id]);

    expect($deLista->puesto_nombre)->toBe('Coliseo Municipal')
        ->and($escrito->puesto_nombre)->toBe('Escuela La Vereda')
        ->and($deLista->municipio_nombre)->toBe('San Martín (Meta)');
});

it('busca el usuario de ingreso sin distinguir mayúsculas', function () {
    $lider = Usuario::factory()->lider()->create(['usuario' => 'L-002']);

    expect(Usuario::query()->porUsuario(' l-002 ')->value('id'))->toBe($lider->id);
});

it('guarda las contraseñas con Argon2id (ADR-09)', function () {
    $usuario = Usuario::factory()->create(['password' => 'AdminNueva2026']);

    expect($usuario->password)->toStartWith('$argon2id$')
        ->and(Hash::check('AdminNueva2026', $usuario->password))->toBeTrue();
});

it('registra auditoría cortando el detalle a 2000 caracteres', function () {
    $admin = Usuario::factory()->admin()->create();

    $evento = Auditoria::registrar($admin, 'usuario_creado', str_repeat('x', 2500), '10.0.0.1');
    Auditoria::registrar(null, 'login_fallido', 'usuario: nadie');

    expect(mb_strlen((string) $evento->detalle))->toBe(2000)
        ->and($evento->usuario_id)->toBe($admin->id)
        ->and(Auditoria::query()->where('accion', 'login_fallido')->value('usuario_id'))->toBeNull()
        ->and(Auditoria::query()->whereNotNull('fecha')->count())->toBe(2);
});

it('normaliza la cédula, el teléfono y el código al asignarlos', function () {
    $usuario = Usuario::factory()->create(['cedula' => '01.234.567', 'telefono' => '+57 310 555 1234', 'codigo' => ' l-007 ']);
    $referido = Referido::factory()->create(['cedula' => ' 0012 ', 'telefono' => '57 310 555 1234']);
    $testigo = Testigo::factory()->create(['cedula' => '1.122.334', 'telefono' => '(57) 300-123.4567']);

    expect($usuario->refresh()->cedula)->toBe('1234567')
        ->and($usuario->telefono)->toBe('3105551234')
        ->and($usuario->codigo)->toBe('L-007')
        ->and($referido->refresh()->cedula)->toBe('12')
        ->and($referido->telefono)->toBe('3105551234')
        ->and($testigo->refresh()->cedula)->toBe('1122334')
        ->and($testigo->telefono)->toBe('3001234567');
});

it('deja vacíos los datos opcionales del usuario', function () {
    $usuario = Usuario::factory()->create(['cedula' => ' . ', 'telefono' => '']);

    expect($usuario->refresh()->cedula)->toBeNull()->and($usuario->telefono)->toBeNull();
});

it('registra la auditoría con la IP de la petición cuando no se indica', function () {
    request()->server->set('REMOTE_ADDR', '203.0.113.9');

    $conIp = Auditoria::registrar(null, 'x');
    $explicita = Auditoria::registrar(null, 'y', null, '10.0.0.1');

    expect($conIp->ip)->toBe('203.0.113.9')->and($explicita->ip)->toBe('10.0.0.1');
});

it('lista los candidatos activos en el orden del tarjetón', function () {
    Candidato::factory()->create(['nombre' => 'Tercero', 'orden' => 3]);
    Candidato::factory()->create(['nombre' => 'Primero', 'orden' => 1]);
    Candidato::factory()->create(['nombre' => 'Retirado', 'orden' => 2, 'activo' => false]);

    expect(Candidato::query()->activos()->pluck('nombre')->all())->toBe(['Primero', 'Tercero']);
});

it('guarda y lee las mesas del testigo como lista de enteros', function () {
    $testigo = Testigo::factory()->create(['mesas' => [3, 1]]);

    expect($testigo->refresh()->mesas)->toBe([3, 1])
        ->and(Testigo::factory()->create()->refresh()->mesas)->toBeNull();
});

it('relaciona el referido con su puesto y su barrio', function () {
    $referido = Referido::factory()->create();

    expect($referido->barrio)->toBeInstanceOf(Barrio::class)
        ->and($referido->puesto)->toBeInstanceOf(Puesto::class)
        ->and($referido->puesto?->municipio?->id)->toBe($referido->municipio_id);
});

it('guarda la hora del reporte E-14 con milisegundos', function () {
    $reporte = ReporteMesa::factory()->create();
    $reporte->forceFill(['actualizado_en' => now()->setTime(10, 0, 0, 123000)])->save();

    $fila = DB::selectOne("select to_char(actualizado_en at time zone 'UTC', 'HH24:MI:SS.MS') as hora from reportes_mesa");

    expect($fila->hora)->toBe('10:00:00.123');
});

describe('Consultas (doc 04 §4)', function () {
    it('lee sus preguntas y opciones en orden, la principal, la opción de la campaña y el estado como enum', function () {
        $consulta = consultaConPreguntas(['A' => ['Sí', 'No'], 'B' => ['Uno', 'Dos']], 'B', 'Dos')->refresh();

        expect($consulta->preguntas->pluck('texto')->all())->toBe(['A', 'B'])
            ->and($consulta->preguntas[0]->opciones->pluck('texto')->all())->toBe(['Sí', 'No'])
            ->and($consulta->preguntaPrincipal()?->texto)->toBe('B')
            ->and($consulta->opcionCampana()?->texto)->toBe('Dos')
            ->and($consulta->estado)->toBe(EstadoConsulta::Abierta)
            ->and($consulta->creada_en)->not->toBeNull()
            ->and($consulta->creadaPor->rol->value)->toBe('admin');
    });

    it('la respuesta guarda una opción por pregunta y su firma', function () {
        $consulta = consultaConPreguntas(['A' => ['Sí', 'No'], 'B' => ['Uno', 'Dos']]);
        $respuesta = ConsultaRespuesta::factory()->responde(['B' => 'Dos'])->create(['consulta_id' => $consulta->id]);
        $igual = ConsultaRespuesta::factory()->responde(['B' => 'Dos'])->create(['consulta_id' => $consulta->id]);
        $otra = ConsultaRespuesta::factory()->create(['consulta_id' => $consulta->id]);

        expect($respuesta->valores()->with('opcion')->get()->map(fn ($v) => $v->opcion->texto)->sort()->values()->all())->toBe(['Dos', 'Sí'])
            ->and($respuesta->anulada)->toBeFalse()
            ->and($respuesta->refresh()->firma)->toBe($igual->refresh()->firma)
            ->and($respuesta->firma)->not->toBe($otra->refresh()->firma);
    });

    it('separa las abiertas y sabe si tiene respuestas, incluidas las anuladas', function () {
        $abierta = Consulta::factory()->create();
        $cerrada = Consulta::factory()->cerrada()->create();
        ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $cerrada->id]);

        expect(Consulta::query()->abiertas()->pluck('id')->all())->toBe([$abierta->id])
            ->and($cerrada->estado)->toBe(EstadoConsulta::Cerrada)
            ->and($cerrada->cerrada_en)->not->toBeNull()
            ->and($abierta->tieneRespuestas())->toBeFalse()
            ->and($cerrada->tieneRespuestas())->toBeTrue();
    });

    it('cuenta como válidas solo las respuestas no anuladas', function () {
        $consulta = Consulta::factory()->create();
        ConsultaRespuesta::factory()->count(2)->create(['consulta_id' => $consulta->id]);
        ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $consulta->id]);

        expect($consulta->respuestas()->validas()->count())->toBe(2)
            ->and($consulta->respuestas()->count())->toBe(3);
    });

    it('filtra por la fecha de captura en hora de Colombia, con ambos días incluidos', function () {
        // 2026-10-20 23:30 en Bogotá = 2026-10-21 04:30 UTC: cuenta para el 20, no para el 21.
        $tarde = ConsultaRespuesta::factory()->create(['capturada_en' => '2026-10-21 04:30:00+00']);
        $temprano = ConsultaRespuesta::factory()->create(['capturada_en' => '2026-10-21 05:00:00+00']);
        ConsultaRespuesta::factory()->create(['capturada_en' => '2026-10-19 04:59:59+00']);

        expect(ConsultaRespuesta::query()->entreFechas('2026-10-20', '2026-10-20')->pluck('id')->all())->toBe([$tarde->id])
            ->and(ConsultaRespuesta::query()->entreFechas('2026-10-21', null)->pluck('id')->all())->toBe([$temprano->id])
            ->and(ConsultaRespuesta::query()->entreFechas(null, '2026-10-21')->count())->toBe(3)
            ->and(ConsultaRespuesta::query()->entreFechas(null, null)->count())->toBe(3);
    });

    it('relaciona asignaciones y respuestas con la consulta, el encuestador y el barrio', function () {
        $asignacion = ConsultaAsignacion::factory()->create();
        $respuesta = ConsultaRespuesta::factory()->create([
            'consulta_id' => $asignacion->consulta_id,
            'encuestador_id' => $asignacion->encuestador_id,
            'barrio_id' => $asignacion->barrio_id,
        ]);

        expect($asignacion->consulta->asignaciones)->toHaveCount(1)
            ->and($asignacion->encuestador->rol->value)->toBe('encuestador')
            ->and($asignacion->barrio->asignaciones)->toHaveCount(1)
            ->and($asignacion->barrio->respuestas)->toHaveCount(1)
            ->and($asignacion->encuestador->asignacionesConsulta)->toHaveCount(1)
            ->and($asignacion->encuestador->respuestasConsulta->first()?->is($respuesta))->toBeTrue()
            ->and($asignacion->meta)->toBe(30);
    });

    it('guarda o borra una asignación por su clave compuesta, sin tocar las otras del mismo barrio o consulta', function () {
        $asignacion = ConsultaAsignacion::factory()->create(['meta' => 30]);
        $otra = ConsultaAsignacion::factory()->create(['consulta_id' => $asignacion->consulta_id, 'barrio_id' => $asignacion->barrio_id, 'meta' => 30]);

        $asignacion->update(['meta' => 50]);
        expect($otra->refresh()->meta)->toBe(30)->and($asignacion->refresh()->meta)->toBe(50);

        $asignacion->delete();
        expect(ConsultaAsignacion::query()->count())->toBe(1);
    });
});
