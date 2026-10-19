<?php

declare(strict_types=1);

use App\Enums\EstadoReferido;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * Datos válidos de un registro en San Martín (municipio con puestos activos).
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosReferido(array $cambios = []): array
{
    $puesto = Puesto::query()->where('nombre', 'I.E. Central')->first()
        ?? Puesto::factory()->create(['nombre' => 'I.E. Central', 'municipio_id' => sanMartin()->id]);
    $barrio = Barrio::query()->where('nombre', 'Centro')->first() ?? Barrio::factory()->create(['nombre' => 'Centro']);

    return [
        'nombre_completo' => 'Ana María Pérez',
        'cedula' => '1234567',
        'telefono' => '3001234567',
        'municipio_id' => $puesto->municipio_id,
        'puesto_id' => $puesto->id,
        'mesa' => '4',
        'barrio_id' => $barrio->id,
        'autorizacion_datos' => true,
        ...$cambios,
    ];
}

/**
 * Barrio escrito a mano: Granada no tiene barrios cargados (RF-REF-02).
 *
 * @return array{barrio_id: null, barrio_texto: string}
 */
function enGranadaSinBarrios(): array
{
    return ['barrio_id' => null, 'barrio_texto' => 'Vereda La Cumbre'];
}

/**
 * @param  array<string, mixed>  $datos
 * @return TestResponse<Response>
 */
function registrarReferido(array $datos, ?Usuario $como = null): TestResponse
{
    $como ??= Usuario::query()->where('codigo', 'L-001')->first() ?? Usuario::factory()->lider()->create(['codigo' => 'L-001']);

    return ingresarComo($como)
        ->from(route('referidos.create'))
        ->post(route('referidos.store'), $datos);
}

describe('RF-REF-01 Validación del formulario', function () {
    it('guarda los datos normalizados a nombre de quien registra', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);

        registrarReferido(datosReferido([
            'nombre_completo' => '  Ana   María  Pérez ',
            'cedula' => ' 01.234.567 ',
            'telefono' => '+57 (300) 123-4567',
            'mesa' => ' 12A ',
        ]), $lider)->assertRedirect(route('referidos.create'))->assertSessionHasNoErrors();

        $referido = Referido::query()->sole();
        expect($referido->nombre_completo)->toBe('Ana María Pérez')
            ->and($referido->cedula)->toBe('1234567')
            ->and($referido->telefono)->toBe('3001234567')
            ->and($referido->mesa)->toBe('12A')
            ->and($referido->lider_id)->toBe($lider->id)
            ->and($referido->registrado_por)->toBe($lider->id)
            ->and($referido->autorizacion_datos)->toBeTrue()
            ->and($referido->estado)->toBe(EstadoReferido::Activo)
            ->and($referido->actualizado_en)->toBeNull();
    });

    it('sin teléfono se rechaza', function () {
        registrarReferido(datosReferido(['telefono' => '']))
            ->assertSessionHasErrors(['telefono' => 'El campo teléfono es obligatorio.']);

        expect(Referido::query()->count())->toBe(0);
    });

    it('rechaza cada dato inválido en su campo', function (array $cambio, string $campo) {
        registrarReferido(datosReferido($cambio))->assertSessionHasErrors($campo);

        expect(Referido::query()->count())->toBe(0);
    })->with([
        'nombre corto' => [['nombre_completo' => 'Ana'], 'nombre_completo'],
        'nombre largo' => [['nombre_completo' => str_repeat('a', 121)], 'nombre_completo'],
        'cédula con letras' => [['cedula' => '12a456'], 'cedula'],
        'cédula corta' => [['cedula' => '0012'], 'cedula'],
        'cédula larga' => [['cedula' => '123456789012'], 'cedula'],
        'sin cédula' => [['cedula' => ''], 'cedula'],
        'teléfono corto' => [['telefono' => '123456'], 'telefono'],
        'teléfono largo' => [['telefono' => '30012345678'], 'telefono'],
        'mesa larga' => [['mesa' => '12345678901'], 'mesa'],
        'sin barrio' => [['barrio_id' => ''], 'barrio_id'],
        'barrio inexistente' => [['barrio_id' => 999999], 'barrio_id'],
        'barrio no numérico' => [['barrio_id' => 'abc'], 'barrio_id'],
    ]);

    it('rechaza un barrio inactivo', function () {
        $inactivo = Barrio::factory()->inactivo()->create();

        registrarReferido(datosReferido(['barrio_id' => $inactivo->id]))
            ->assertSessionHasErrors(['barrio_id' => 'Elija un barrio o vereda de la lista.']);
    });

    it('el largo del nombre se mide después de colapsar los espacios', function () {
        // Sin colapsar tendría 10 caracteres; colapsado queda "Ab c" (4) y no llega al mínimo de 5.
        registrarReferido(datosReferido(['nombre_completo' => '  Ab   c  ']))
            ->assertSessionHasErrors('nombre_completo');
    });

    it('se permite registrar sin mesa', function () {
        registrarReferido(datosReferido(['mesa' => '  ']))->assertSessionHasNoErrors();

        expect(Referido::query()->sole()->mesa)->toBeNull();
    });
});

describe('RF-REF-02 Lugar de votación', function () {
    it('sin municipio se rechaza', function (mixed $municipio) {
        registrarReferido(datosReferido(['municipio_id' => $municipio]))
            ->assertSessionHasErrors('municipio_id');
    })->with(['vacío' => [''], 'inexistente' => [999999], 'no numérico' => ['abc']]);

    it('en un municipio con puestos cargados, el puesto debe ser de la lista', function () {
        registrarReferido(datosReferido(['puesto_id' => null, 'puesto_texto' => 'Escuela nueva']))
            ->assertSessionHasErrors(['puesto_id' => 'El campo puesto es obligatorio.']);
    });

    it('en un municipio sin puestos cargados, el puesto se escribe a mano', function () {
        registrarReferido(datosReferido([
            'municipio_id' => granada()->id,
            'puesto_id' => null,
            'puesto_texto' => '  Escuela   rural ',
            ...enGranadaSinBarrios(),
        ]))->assertSessionHasNoErrors();

        $referido = Referido::query()->sole();
        expect($referido->municipio_id)->toBe(granada()->id)
            ->and($referido->puesto_id)->toBeNull()
            ->and($referido->puesto_texto)->toBe('Escuela rural');
    });

    it('un municipio con solo puestos inactivos se trata como sin puestos', function () {
        Puesto::factory()->inactivo()->create(['municipio_id' => granada()->id]);

        registrarReferido(datosReferido(['municipio_id' => granada()->id, 'puesto_id' => null, 'puesto_texto' => 'Escuela rural', ...enGranadaSinBarrios()]))
            ->assertSessionHasNoErrors();
    });

    it('sin puestos cargados, el nombre del puesto es obligatorio y de 3 a 120 caracteres', function (string $texto) {
        registrarReferido(datosReferido(['municipio_id' => granada()->id, 'puesto_id' => null, 'puesto_texto' => $texto]))
            ->assertSessionHasErrors('puesto_texto');
    })->with(['vacío' => [''], 'corto' => ['Es'], 'largo' => [str_repeat('a', 121)]]);

    it('el barrio se elige entre los del municipio de votación', function () {
        $deGranada = Barrio::factory()->de(granada())->create(['nombre' => 'El Bosque']);

        registrarReferido(datosReferido(['barrio_id' => $deGranada->id]))
            ->assertSessionHasErrors(['barrio_id' => 'Elija un barrio o vereda de la lista.']);

        Puesto::factory()->create(['nombre' => 'Coliseo', 'municipio_id' => granada()->id]);
        registrarReferido(datosReferido(['municipio_id' => granada()->id, 'puesto_id' => Puesto::query()->where('nombre', 'Coliseo')->value('id'), 'barrio_id' => $deGranada->id]))
            ->assertSessionHasNoErrors();

        expect(Referido::query()->sole()->barrio_id)->toBe($deGranada->id);
    });

    it('en un municipio con barrios cargados, el barrio debe ser de la lista', function () {
        registrarReferido(datosReferido(['barrio_id' => null, 'barrio_texto' => 'Barrio nuevo']))
            ->assertSessionHasErrors(['barrio_id' => 'El campo barrio es obligatorio.']);
    });

    it('en un municipio sin barrios cargados, el barrio o vereda se escribe a mano', function () {
        registrarReferido(datosReferido([
            'municipio_id' => granada()->id,
            'puesto_id' => null,
            'puesto_texto' => 'Escuela rural',
            'barrio_id' => null,
            'barrio_texto' => '  Vereda   La Cumbre ',
        ]))->assertSessionHasNoErrors();

        $referido = Referido::query()->sole();
        expect($referido->barrio_id)->toBeNull()
            ->and($referido->barrio_texto)->toBe('Vereda La Cumbre')
            ->and($referido->barrio_nombre)->toBe('Vereda La Cumbre');
    });

    it('un municipio con solo barrios inactivos se trata como sin barrios', function () {
        Barrio::factory()->de(granada())->inactivo()->create();

        registrarReferido(datosReferido(['municipio_id' => granada()->id, 'puesto_id' => null, 'puesto_texto' => 'Escuela rural', ...enGranadaSinBarrios()]))
            ->assertSessionHasNoErrors();
    });

    it('sin barrios cargados, el nombre del barrio es obligatorio y de 3 a 100 caracteres', function (string $texto) {
        registrarReferido(datosReferido(['municipio_id' => granada()->id, 'puesto_id' => null, 'puesto_texto' => 'Escuela rural', 'barrio_id' => null, 'barrio_texto' => $texto]))
            ->assertSessionHasErrors('barrio_texto');
    })->with(['vacío' => [''], 'corto' => ['Es'], 'largo' => [str_repeat('a', 101)]]);

    it('con un barrio de la lista, el texto escrito se descarta', function () {
        registrarReferido(datosReferido(['barrio_texto' => 'Otro barrio']))->assertSessionHasNoErrors();

        expect(Referido::query()->sole()->barrio_texto)->toBeNull();
    });

    it('un puesto de otro municipio se rechaza', function () {
        $deGranada = Puesto::factory()->create(['municipio_id' => granada()->id]);

        registrarReferido(datosReferido(['puesto_id' => $deGranada->id]))
            ->assertSessionHasErrors(['puesto_id' => 'Elija un puesto de la lista del municipio.']);
    });

    it('un puesto inactivo se rechaza', function () {
        $inactivo = Puesto::factory()->inactivo()->create(['municipio_id' => sanMartin()->id]);

        registrarReferido(datosReferido(['puesto_id' => $inactivo->id]))->assertSessionHasErrors('puesto_id');
    });

    it('con un puesto de la lista, el texto escrito se descarta', function () {
        registrarReferido(datosReferido(['puesto_texto' => 'Otro puesto']))->assertSessionHasNoErrors();

        expect(Referido::query()->sole()->puesto_texto)->toBeNull();
    });
});

describe('RF-REF-03 Registrar', function () {
    it('sin la autorización de datos se rechaza', function (mixed $autorizacion) {
        registrarReferido(datosReferido(['autorizacion_datos' => $autorizacion]))
            ->assertSessionHasErrors(['autorizacion_datos' => 'Debe confirmar que la persona autorizó el tratamiento de sus datos.']);

        expect(Referido::query()->count())->toBe(0);
    })->with(['sin marcar' => [false], 'ausente' => [null]]);

    it('con la autorización desactivada se registra sin la casilla', function () {
        config(['campana.autorizacion_datos' => false]);

        registrarReferido(datosReferido(['autorizacion_datos' => null]))->assertSessionHasNoErrors();

        expect(Referido::query()->sole()->autorizacion_datos)->toBeFalse();
    });

    it('registra, avisa y audita el registro', function () {
        $respuesta = registrarReferido(datosReferido())->assertSessionHasNoErrors();

        $referido = Referido::query()->sole();
        expect(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'exito', 'mensaje' => 'Persona registrada'])
            ->and(detallesDeAuditoria('registro'))->toBe(["referido #{$referido->id}, cédula 1234567"])
            ->and(detallesDeAuditoria('registro_duplicado'))->toBe([]);
    });

    it('el coordinador y el administrador también registran a su nombre', function (string $rol) {
        $quien = Usuario::factory()->{$rol}()->create();

        registrarReferido(datosReferido(), $quien)->assertSessionHasNoErrors();

        expect(Referido::query()->sole()->only(['lider_id', 'registrado_por']))
            ->toBe(['lider_id' => $quien->id, 'registrado_por' => $quien->id]);
    })->with(['coordinador' => ['coordinador'], 'administrador' => ['admin']]);

    it('el testigo y el encuestador no registran', function (string $rol) {
        $quien = Usuario::factory()->{$rol}()->create();

        ingresarComo($quien)->get(route('referidos.create'))->assertForbidden();
        registrarReferido(datosReferido(), $quien)->assertForbidden();

        expect(Referido::query()->count())->toBe(0);
    })->with(['testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('el mismo líder no puede repetir una cédula activa', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);
        Referido::factory()->de($lider)->create(['cedula' => '1234567']);

        registrarReferido(datosReferido(['cedula' => '1.234.567', 'confirmar_duplicado' => true]), $lider)
            ->assertSessionHasErrors(['cedula' => 'Usted ya tiene registrada a esta persona (misma cédula).']);

        expect(Referido::query()->count())->toBe(1);
    });

    it('una cédula que el líder descartó se puede registrar de nuevo, sin marca de duplicado', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);
        Referido::factory()->de($lider)->descartado()->create(['cedula' => '1234567']);

        registrarReferido(datosReferido(), $lider)->assertSessionHasNoErrors();

        expect(Referido::query()->activos()->count())->toBe(1)
            ->and(detallesDeAuditoria('registro'))->toHaveCount(2);
    });

    it('sin confirmar, un duplicado pide confirmación sin decir quién la tiene', function () {
        $otro = Usuario::factory()->lider()->create(['codigo' => 'L-077', 'nombre' => 'Beto Ruiz']);
        Referido::factory()->de($otro)->create(['cedula' => '1234567']);

        $respuesta = registrarReferido(datosReferido())
            ->assertSessionHasErrors(['confirmar_duplicado' => 'Esta persona ya fue registrada por otro líder. Si continúa, el registro quedará marcado como DUPLICADO para que la coordinación resuelva el cruce.']);

        $errores = json_encode(session('errors')->getBag('default')->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        expect($errores)->not->toContain('L-077')
            ->and($errores)->not->toContain('Beto')
            ->and(Referido::query()->count())->toBe(1);
        $respuesta->assertSessionMissing('toast');
    });

    it('confirmado, se registra marcado como duplicado', function () {
        Referido::factory()->de(Usuario::factory()->lider()->create())->create(['cedula' => '1234567']);

        $respuesta = registrarReferido(datosReferido(['confirmar_duplicado' => true]))->assertSessionHasNoErrors();

        $nuevo = Referido::query()->latest('id')->first();
        expect(Referido::query()->duplicados()->whereKey($nuevo?->id)->exists())->toBeTrue()
            ->and(flashInertia($respuesta, 'toast'))->toBe(['tipo' => 'aviso', 'mensaje' => 'Registrado (marcado como duplicado)'])
            ->and(detallesDeAuditoria('registro_duplicado'))->toBe(["referido #{$nuevo?->id}, cédula 1234567"]);
    });

    it('un líder de otro coordinador también puede registrar esa cédula', function () {
        $c1 = Usuario::factory()->coordinador()->create();
        $c2 = Usuario::factory()->coordinador()->create();
        Referido::factory()->de(Usuario::factory()->lider($c1)->create())->create(['cedula' => '1234567']);

        registrarReferido(datosReferido(['confirmar_duplicado' => true]), Usuario::factory()->lider($c2)->create())
            ->assertSessionHasNoErrors();

        expect(Referido::query()->where('cedula', '1234567')->activos()->count())->toBe(2);
    });

    it('un registro descartado de otro líder no cuenta como duplicado', function () {
        Referido::factory()->de(Usuario::factory()->lider()->create())->descartado()->create(['cedula' => '1234567']);

        registrarReferido(datosReferido())->assertSessionHasNoErrors();

        expect(detallesDeAuditoria('registro_duplicado'))->toBe([]);
    });

    it('si otro registro igual entra al mismo tiempo, responde con el error de la cédula', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);
        $datos = datosReferido();
        Referido::creating(function () use ($lider, $datos): void {
            // Simula otro envío simultáneo del mismo líder: el insert choca con el índice único.
            DB::table('referidos')->insert([
                ...collect($datos)->except(['autorizacion_datos'])->all(),
                'lider_id' => $lider->id,
                'registrado_por' => $lider->id,
            ]);
        });

        registrarReferido($datos, $lider)
            ->assertSessionHasErrors(['cedula' => 'Usted ya tiene registrada a esta persona (misma cédula).']);
        Referido::flushEventListeners();

        expect(Referido::query()->count())->toBe(0)
            ->and(detallesDeAuditoria('registro'))->toBe([]);
    });

    it('confirmar_duplicado debe ser verdadero o falso', function () {
        registrarReferido(datosReferido(['confirmar_duplicado' => 'quizá']))->assertSessionHasErrors('confirmar_duplicado');
    });

    it('el soporte no se salta la autorización', function () {
        $soporte = Usuario::factory()->soporte()->create();
        $lider = Usuario::factory()->lider()->create();

        registrarReferido(datosReferido(['autorizacion_datos' => false, 'lider_id' => $lider->id]), $soporte)
            ->assertSessionHasErrors('autorizacion_datos');
    });
});

describe('RF-REF-03 El soporte registra a nombre de un líder (RN-20)', function () {
    it('la persona queda a nombre del líder elegido y el soporte como quien la registró', function () {
        $soporte = Usuario::factory()->soporte()->create();
        $lider = Usuario::factory()->lider()->create();

        registrarReferido(datosReferido(['lider_id' => $lider->id]), $soporte)->assertSessionHasNoErrors();

        $referido = Referido::query()->sole();
        expect($referido->lider_id)->toBe($lider->id)
            ->and($referido->registrado_por)->toBe($soporte->id)
            ->and(Referido::query()->where('lider_id', $soporte->id)->exists())->toBeFalse();
    });

    it('el líder responsable es obligatorio y debe ser un líder, coordinador o administrador activo', function (Closure $destino) {
        $soporte = Usuario::factory()->soporte()->create();

        registrarReferido(datosReferido(['lider_id' => $destino($soporte)]), $soporte)->assertSessionHasErrors('lider_id');

        expect(Referido::query()->count())->toBe(0);
    })->with([
        'sin elegir' => [fn () => null],
        'él mismo' => [fn (Usuario $soporte) => $soporte->id],
        'inactivo' => [fn () => Usuario::factory()->lider()->inactivo()->create()->id],
        'testigo' => [fn () => Usuario::factory()->testigo()->create()->id],
        'encuestador' => [fn () => Usuario::factory()->encuestador()->create()->id],
        'que no existe' => [fn () => 999999],
    ]);

    it('acepta como responsable a un coordinador o a un administrador', function (string $rol) {
        $soporte = Usuario::factory()->soporte()->create();
        $destino = Usuario::factory()->{$rol}()->create();

        registrarReferido(datosReferido(['lider_id' => $destino->id]), $soporte)->assertSessionHasNoErrors();

        expect(Referido::query()->sole()->lider_id)->toBe($destino->id);
    })->with(['coordinador' => ['coordinador'], 'administrador' => ['admin']]);

    it('revisa el duplicado contra el líder elegido', function () {
        $soporte = Usuario::factory()->soporte()->create();
        $lider = Usuario::factory()->lider()->create();
        $otro = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create(['cedula' => '1234567']);

        registrarReferido(datosReferido(['lider_id' => $lider->id]), $soporte)
            ->assertSessionHasErrors(['cedula' => 'El líder responsable ya tiene registrada a esta persona (misma cédula).']);
        registrarReferido(datosReferido(['lider_id' => $otro->id]), $soporte)->assertSessionHasErrors('confirmar_duplicado');
        registrarReferido(datosReferido(['lider_id' => $otro->id, 'confirmar_duplicado' => true]), $soporte)->assertSessionHasNoErrors();

        expect(Referido::query()->where('lider_id', $otro->id)->count())->toBe(1);
    });

    it('para los demás usuarios el líder enviado se ignora: registran a su nombre', function () {
        $admin = Usuario::factory()->admin()->create();
        $lider = Usuario::factory()->lider()->create();

        registrarReferido(datosReferido(['lider_id' => $lider->id]), $admin)->assertSessionHasNoErrors();

        expect(Referido::query()->sole()->lider_id)->toBe($admin->id);
    });

    it('solo el soporte recibe la lista de líderes, sin él mismo, ni inactivos, testigos o encuestadores', function () {
        $soporte = Usuario::factory()->soporte()->create();
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);
        $coord = Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        Usuario::factory()->lider()->inactivo()->create();
        Usuario::factory()->testigo()->create();
        Usuario::factory()->encuestador()->create();
        sanMartin();

        ingresarComo($soporte)->get(route('referidos.create'))
            ->assertInertia(fn (Assert $p) => $p->where('catalogos.lideres', [
                ['id' => $admin->id, 'codigo' => 'A-001', 'nombre' => $admin->nombre, 'rol' => 'admin', 'activo' => true],
                ['id' => $coord->id, 'codigo' => 'C-001', 'nombre' => $coord->nombre, 'rol' => 'coordinador', 'activo' => true],
                ['id' => $lider->id, 'codigo' => 'L-001', 'nombre' => $lider->nombre, 'rol' => 'lider', 'activo' => true],
            ]));
        ingresarComo($admin)->get(route('referidos.create'))
            ->assertInertia(fn (Assert $p) => $p->where('catalogos.lideres', []));
    });
});

describe('RF-REF-11 Catálogos de Registrar', function () {
    it('trae los puestos y barrios activos y el municipio predeterminado', function () {
        $puesto = Puesto::factory()->create(['nombre' => 'I.E. Central', 'municipio_id' => sanMartin()->id, 'mesas' => 12]);
        Puesto::factory()->inactivo()->create(['municipio_id' => sanMartin()->id]);
        Barrio::factory()->create(['nombre' => 'Centro']);
        Barrio::factory()->create(['nombre' => 'Álamos']);
        Barrio::factory()->inactivo()->create(['nombre' => 'Viejo']);

        ingresarComo(Usuario::factory()->lider()->create())->get(route('referidos.create'))
            ->assertInertia(fn (Assert $p) => $p->component('Registrar/Create')
                ->where('catalogos.puestos', [[
                    'id' => $puesto->id, 'nombre' => 'I.E. Central', 'municipio_id' => sanMartin()->id, 'mesas' => 12,
                ]])
                ->where('catalogos.barrios', fn (Collection $barrios) => $barrios->pluck('nombre')->all() === ['Álamos', 'Centro']
                    && $barrios->pluck('municipio_id')->unique()->all() === [sanMartin()->id])
                ->where('catalogos.municipio_predeterminado', sanMartin()->id));
    });

    it('sin barrios activos la lista llega vacía', function () {
        sanMartin();
        Barrio::factory()->inactivo()->create();

        ingresarComo(Usuario::factory()->admin()->create())->get(route('referidos.create'))
            ->assertInertia(fn (Assert $p) => $p->where('catalogos.barrios', []));
    });

    it('los municipios llegan diferidos y en orden alfabético español', function () {
        sanMartin();
        foreach (['Oiba', 'Ñuñoa', 'Ábrego', 'Nunchía'] as $nombre) {
            Municipio::factory()->create(['departamento' => 'Prueba', 'nombre' => $nombre]);
        }

        ingresarComo(Usuario::factory()->lider()->create())->get(route('referidos.create'))
            ->assertInertia(fn (Assert $p) => $p->missing('municipios')
                ->loadDeferredProps(fn (Assert $diferidas) => $diferidas->where(
                    'municipios',
                    fn (Collection $municipios) => $municipios->where('departamento', 'Prueba')->pluck('nombre')->values()->all()
                        === ['Ábrego', 'Nunchía', 'Ñuñoa', 'Oiba'],
                )));
    });
});
