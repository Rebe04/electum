<?php

declare(strict_types=1);

use App\Models\Candidato;
use App\Models\Puesto;
use App\Models\ReporteMesa;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\freezeTime;
use function Pest\Laravel\travel;

beforeEach(function () {
    Storage::fake('local');
});

/** @return array<int, int> votos guardados del reporte, por candidato */
function votosDe(ReporteMesa $reporte): array
{
    return $reporte->votos()->orderBy('candidato_id')->pluck('votos', 'candidato_id')->all();
}

describe('RF-DIA-04 Enviar reporte E-14', function () {
    it('crea el reporte con sus votos, guarda la foto en el disco privado, audita y responde 201 sin alertas', function () {
        [$a, $b] = candidatosE14();
        $usuario = testigoQueReporta(['mesas' => [1, 2]]);
        $testigo = $usuario->testigo()->firstOrFail();

        $respuesta = ingresarComo($usuario)->postJson(route('reportes.store'), datosE14([$a, $b], ['mesa' => 2, 'observaciones' => 'Sin novedad']))
            ->assertCreated();

        $reporte = ReporteMesa::query()->sole();
        $respuesta->assertExactJson(['id' => $reporte->id, 'alertas' => []]);
        expect($reporte->only(['testigo_id', 'puesto_id', 'mesa', 'sufragantes', 'votos_urna', 'blanco', 'nulos', 'no_marcados', 'observaciones', 'enviado_por']))
            ->toBe([
                'testigo_id' => $testigo->id, 'puesto_id' => $testigo->puesto_id, 'mesa' => 2, 'sufragantes' => 100, 'votos_urna' => 90,
                'blanco' => 5, 'nulos' => 3, 'no_marcados' => 2, 'observaciones' => 'Sin novedad', 'enviado_por' => $usuario->id,
            ])
            ->and($reporte->actualizado_en)->toBeNull()
            ->and($reporte->foto)->toMatch('#^e14/[0-9a-f]{32}\.jpg$#')
            ->and(votosDe($reporte))->toBe([$a->id => 50, $b->id => 30])
            ->and(detallesDeAuditoria('e14_reportado'))->toBe(['Colegio Central mesa 2']);
        Storage::disk('local')->assertExists($reporte->foto);
    });

    it('rechaza una mesa que no está entre las suyas', function () {
        $candidatos = candidatosE14();
        $usuario = testigoQueReporta(['mesas' => [1, 2]]);

        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos, ['mesa' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mesa' => 'La mesa 3 no está entre sus mesas.']);

        expect(ReporteMesa::query()->count())->toBe(0);
    });

    it('sin mesas asignadas acepta solo las del puesto', function () {
        $candidatos = candidatosE14();
        $usuario = testigoQueReporta(['mesas' => null]);

        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos, ['mesa' => 7]))->assertJsonValidationErrors('mesa');
        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos, ['mesa' => 6]))->assertCreated();
    });

    it('si el puesto no tiene mesas definidas, acepta de la 1 a la 500', function (mixed $mesa, bool $valida) {
        $candidatos = candidatosE14();
        $usuario = testigoQueReporta(['mesas' => null], Puesto::factory()->create(['mesas' => null]));

        $respuesta = ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos, ['mesa' => $mesa]));

        $valida ? $respuesta->assertCreated() : $respuesta->assertJsonValidationErrors('mesa');
    })->with([
        '1' => [1, true],
        '500' => [500, true],
        '501' => [501, false],
        '0' => [0, false],
        'texto' => ['dos', false],
        'decimal' => ['1.5', false],
    ]);

    it('sin foto se rechaza la primera vez', function () {
        $candidatos = candidatosE14();

        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14($candidatos, ['foto' => null]))
            ->assertJsonValidationErrors(['foto' => 'El campo foto es obligatorio.']);
    });

    it('si falta un número se rechaza, con el nombre del campo', function (string $campo, string $mensaje) {
        [$a, $b] = candidatosE14();
        $datos = datosE14([$a, $b]);
        $clave = $campo === 'votos' ? "votos.{$a->id}" : $campo;

        if ($campo === 'votos') {
            $datos['votos'] = [$b->id => 30];
        } else {
            $datos[$campo] = '';
        }

        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), $datos)
            ->assertJsonValidationErrors([$clave => $mensaje]);
    })->with([
        'candidato' => ['votos', 'El campo los votos de Lista A es obligatorio.'],
        'urna' => ['votos_urna', 'El campo el total de votos en la urna es obligatorio.'],
        'blanco' => ['blanco', 'El campo los votos en blanco es obligatorio.'],
        'nulos' => ['nulos', 'El campo los votos nulos es obligatorio.'],
        'no marcados' => ['no_marcados', 'El campo los votos no marcados es obligatorio.'],
    ]);

    it('los números van de 0 a 5000; sufragantes es opcional', function () {
        [$a, $b] = candidatosE14();
        $usuario = testigoQueReporta();

        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14([$a, $b], [
            'votos' => [$a->id => 5001, $b->id => -1], 'sufragantes' => 5001, 'blanco' => 1.5,
        ]))->assertJsonValidationErrors([
            "votos.{$a->id}" => 'El campo los votos de Lista A tiene que estar entre 0 y 5000.',
            "votos.{$b->id}" => 'El campo los votos de Lista B tiene que estar entre 0 y 5000.',
            'sufragantes' => 'El campo el total de sufragantes (E-11) tiene que estar entre 0 y 5000.',
            'blanco' => 'El campo los votos en blanco debe ser un número entero.',
        ]);

        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14([$a, $b], ['sufragantes' => null]))->assertCreated();
        expect(ReporteMesa::query()->value('sufragantes'))->toBeNull();
    });

    it('las observaciones tienen máximo 500 caracteres', function () {
        $candidatos = candidatosE14();

        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14($candidatos, ['observaciones' => str_repeat('a', 501)]))
            ->assertJsonValidationErrors('observaciones');
    });

    it('sin candidatos activos no se puede reportar', function () {
        $inactivo = Candidato::factory()->create(['activo' => false]);

        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14([$inactivo, $inactivo], ['votos' => []]))
            ->assertJsonValidationErrors(['votos' => 'La coordinación aún no ha cargado los candidatos del E-14.']);
    });

    it('guarda solo los votos de los candidatos activos', function () {
        [$a, $b] = candidatosE14();
        $inactivo = Candidato::factory()->create(['activo' => false]);

        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14([$a, $b], [
            'votos' => [$a->id => 50, $b->id => 30, $inactivo->id => 9, 999999 => 1],
        ]))->assertCreated();

        expect(votosDe(ReporteMesa::query()->firstOrFail()))->toBe([$a->id => 50, $b->id => 30]);
    });

    it('reenviar el mismo reporte no lo duplica (respuesta de reintento, 200)', function () {
        $candidatos = candidatosE14();
        $usuario = testigoQueReporta();
        $datos = datosE14($candidatos, ['cliente_id' => 'ABCDEF12-3456']);

        $id = ingresarComo($usuario)->postJson(route('reportes.store'), $datos)->assertCreated()->json('id');

        // Mismo cliente_id (sin distinguir mayúsculas), aunque cambien los datos o falte la foto.
        ingresarComo($usuario)->postJson(route('reportes.store'), ['cliente_id' => 'abcdef12-3456', 'mesa' => 1, 'votos_urna' => 1])
            ->assertOk()
            ->assertExactJson(['id' => $id, 'alertas' => [], 'repetido' => true]);

        expect(ReporteMesa::query()->count())->toBe(1)
            ->and(ReporteMesa::query()->value('votos_urna'))->toBe(90)
            ->and(detallesDeAuditoria('e14_reportado'))->toHaveCount(1)
            ->and(detallesDeAuditoria('e14_corregido'))->toBe([]);
    });

    it('el cliente_id de otro testigo no cuenta como reintento', function () {
        $candidatos = candidatosE14();
        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14($candidatos, ['cliente_id' => 'mismo-cliente-1']))->assertCreated();

        ingresarComo(testigoQueReporta(['mesas' => [1]]))->postJson(route('reportes.store'), datosE14($candidatos, ['cliente_id' => 'mismo-cliente-1']))
            ->assertCreated()
            ->assertJsonMissingPath('repetido');
    });

    it('rechaza un cliente_id no válido', function (mixed $cliente) {
        $candidatos = candidatosE14();

        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14($candidatos, ['cliente_id' => $cliente]))
            ->assertJsonValidationErrors('cliente_id');
    })->with(['corto' => 'abc', 'símbolos' => 'abc_def!123', 'vacío' => '', 'largo' => str_repeat('a', 65)]);

    it('se corrige una mesa sin tomar otra foto: reemplaza los votos y conserva la foto', function () {
        [$a, $b] = candidatosE14();
        $usuario = testigoQueReporta();
        freezeTime();
        $id = ingresarComo($usuario)->postJson(route('reportes.store'), datosE14([$a, $b]))->json('id');
        $foto = ReporteMesa::query()->value('foto');
        travel(5)->minutes();

        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14([$a, $b], [
            'foto' => null, 'votos' => [$a->id => 60, $b->id => 20], 'observaciones' => 'Corregido',
        ]))->assertOk()->assertExactJson(['id' => $id, 'alertas' => []]);

        $reporte = ReporteMesa::query()->sole();
        expect($reporte->id)->toBe($id)
            ->and($reporte->foto)->toBe($foto)
            ->and($reporte->observaciones)->toBe('Corregido')
            ->and($reporte->actualizado_en?->format('Y-m-d H:i:s.v'))->toBe(now()->format('Y-m-d H:i:s.v'))
            ->and(votosDe($reporte))->toBe([$a->id => 60, $b->id => 20])
            ->and(detallesDeAuditoria('e14_corregido'))->toBe(['Colegio Central mesa 1']);
        Storage::disk('local')->assertExists($foto);
    });

    it('al corregir con otra foto borra la anterior', function () {
        $candidatos = candidatosE14();
        $usuario = testigoQueReporta();
        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos));
        $anterior = ReporteMesa::query()->value('foto');

        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos, [
            'foto' => UploadedFile::fake()->image('otra.png', 600, 800),
        ]))->assertOk();

        $nueva = ReporteMesa::query()->value('foto');
        expect($nueva)->not->toBe($anterior)->toEndWith('.png');
        Storage::disk('local')->assertMissing($anterior);
        Storage::disk('local')->assertExists($nueva);
    });

    it('una foto de más de 1,5 MB se rechaza; una de hasta 1,5 MB se acepta', function () {
        $candidatos = candidatosE14();
        $usuario = testigoQueReporta();

        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos, [
            'foto' => UploadedFile::fake()->image('grande.jpg', 800, 1000)->size(1537),
        ]))->assertJsonValidationErrors('foto');

        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos, [
            'foto' => UploadedFile::fake()->image('justa.jpg', 800, 1000)->size(1536),
        ]))->assertCreated();
    });

    it('la foto debe ser una imagen JPG, PNG o WEBP de verdad', function (UploadedFile $foto) {
        $candidatos = candidatosE14();

        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14($candidatos, ['foto' => $foto]))
            ->assertJsonValidationErrors('foto');
    })->with([
        'pdf' => fn () => UploadedFile::fake()->create('e14.pdf', 100, 'application/pdf'),
        'gif' => fn () => UploadedFile::fake()->image('e14.gif'),
        // Archivo real (el falso de Laravel informa el tipo según la extensión): se revisa el contenido.
        'texto con extensión jpg' => fn () => new UploadedFile(archivoTemporal(str_repeat('no es imagen ', 50), 'jpg'), 'e14.jpg', 'image/jpeg', null, true),
    ]);

    it('limita los envíos a 30 por minuto y usuario', function () {
        $candidatos = candidatosE14();
        $usuario = testigoQueReporta(['mesas' => null], Puesto::factory()->create(['mesas' => null]));

        foreach (range(1, 30) as $mesa) {
            ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos, ['mesa' => $mesa]))->assertCreated();
        }

        ingresarComo($usuario)->postJson(route('reportes.store'), datosE14($candidatos, ['mesa' => 31]))->assertTooManyRequests();
        // El límite es por usuario: otro testigo sigue reportando.
        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14($candidatos))->assertCreated();
    });
});

describe('RF-DIA-06 Alertas del reporte', function () {
    it('una mesa descuadrada genera las dos alertas', function () {
        [$a, $b] = candidatosE14();

        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14([$a, $b], [
            'sufragantes' => 80, 'votos_urna' => 95,
        ]))->assertCreated()->assertJsonPath('alertas', [
            'La suma de votos (90) no coincide con los votos en la urna (95).',
            'Hay más votos en la urna (95) que sufragantes (80).',
        ]);
    });

    it('sin sufragantes no compara la urna con ellos', function () {
        $candidatos = candidatosE14();

        ingresarComo(testigoQueReporta())->postJson(route('reportes.store'), datosE14($candidatos, ['sufragantes' => null, 'votos_urna' => 90]))
            ->assertJsonPath('alertas', []);
    });

    it('el reintento responde las alertas del reporte guardado', function () {
        $candidatos = candidatosE14();
        $usuario = testigoQueReporta();
        $datos = datosE14($candidatos, ['votos_urna' => 91]);
        ingresarComo($usuario)->postJson(route('reportes.store'), $datos);

        ingresarComo($usuario)->postJson(route('reportes.store'), ['cliente_id' => $datos['cliente_id']])
            ->assertOk()->assertJsonPath('alertas', ['La suma de votos (90) no coincide con los votos en la urna (91).']);
    });
});
