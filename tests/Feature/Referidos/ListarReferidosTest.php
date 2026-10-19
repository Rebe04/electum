<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * Visibilidad de doc 08: C-001 con L-001 y L-002, C-002 con L-003; L-001 tiene 2 registros,
 * L-002 y L-003 uno cada uno.
 *
 * @return array<string, Usuario>
 */
function escenarioRegistros(): array
{
    $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
    $c1 = Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);
    $c2 = Usuario::factory()->coordinador()->create(['codigo' => 'C-002']);
    $l1 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-001']);
    $l2 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-002']);
    $l3 = Usuario::factory()->lider($c2)->create(['codigo' => 'L-003']);

    Referido::factory()->count(2)->de($l1)->create();
    Referido::factory()->de($l2)->create();
    Referido::factory()->de($l3)->create();

    return compact('admin', 'c1', 'c2', 'l1', 'l2', 'l3');
}

/**
 * @param  array<string, mixed>  $filtros
 * @return TestResponse<Response>
 */
function listarRegistros(Usuario $como, array $filtros = []): TestResponse
{
    return ingresarComo($como)->get(route('referidos.index', $filtros));
}

/**
 * Ids de las filas de la página, en orden.
 *
 * @param  TestResponse<Response>  $respuesta
 * @return list<int>
 */
function idsListados(TestResponse $respuesta): array
{
    $ids = [];
    $respuesta->assertOk()->assertInertia(function (Assert $p) use (&$ids) {
        $p->component('Registros/Index');
        $ids = array_values(array_map(fn (array $fila): int => $fila['id'], $p->toArray()['props']['filas']['data']));
    });

    return $ids;
}

/**
 * @param  Collection<int, Referido>|list<Referido>  $referidos
 * @return list<int>
 */
function idsDesc(Collection|array $referidos): array
{
    $ids = array_map(fn (Referido $referido): int => $referido->id, collect($referidos)->all());
    rsort($ids);

    return $ids;
}

describe('RN-02 Visibilidad por rol', function () {
    it('cada rol ve solo los registros de su alcance', function () {
        $u = escenarioRegistros();
        $de = fn (Usuario ...$lideres) => idsDesc(Referido::query()->whereIn('lider_id', collect($lideres)->pluck('id'))->get());

        expect(idsListados(listarRegistros($u['l1'])))->toBe($de($u['l1']))
            ->and(idsListados(listarRegistros($u['l2'])))->toBe($de($u['l2']))
            ->and(idsListados(listarRegistros($u['c1'])))->toBe($de($u['c1'], $u['l1'], $u['l2']))
            ->and(idsListados(listarRegistros($u['c2'])))->toBe($de($u['c2'], $u['l3']))
            ->and(idsListados(listarRegistros($u['admin'])))->toBe(idsDesc(Referido::all()));
    });

    it('un coordinador también ve sus propios registros', function () {
        $u = escenarioRegistros();
        $propio = Referido::factory()->de($u['c1'])->create();

        expect(idsListados(listarRegistros($u['c1'])))->toContain($propio->id);
    });

    it('el testigo y el encuestador no ven registros', function (string $rol) {
        listarRegistros(Usuario::factory()->{$rol}()->create())->assertForbidden();
    })->with(['testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('el soporte lista como un administrador', function () {
        escenarioRegistros();

        expect(idsListados(listarRegistros(Usuario::factory()->soporte()->create())))->toBe(idsDesc(Referido::all()));
    });
});

describe('RF-REF-05 Filas', function () {
    it('trae los datos del registro, su lugar, su líder y si está duplicado', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001', 'nombre' => 'Ana Pérez']);
        $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id]);
        $barrio = Barrio::factory()->create(['nombre' => 'Centro']);
        $referido = Referido::factory()->de($lider)->create([
            'nombre_completo' => 'María López', 'cedula' => '100', 'telefono' => '3001234567',
            'municipio_id' => sanMartin()->id, 'puesto_id' => $puesto->id, 'mesa' => '1', 'barrio_id' => $barrio->id,
        ]);
        Referido::factory()->count(2)->create(['cedula' => '100', 'nombre_completo' => 'Otra Persona']);
        Referido::factory()->descartado()->create(['cedula' => '100', 'nombre_completo' => 'Otra Persona']);

        listarRegistros(Usuario::factory()->admin()->create(), ['q' => 'María López'])
            ->assertInertia(fn (Assert $p) => $p->where('filas.data.0', [
                'id' => $referido->id,
                'nombre_completo' => 'María López',
                'cedula' => '100',
                'telefono' => '3001234567',
                'municipio_id' => sanMartin()->id,
                'municipio' => 'San Martín (Meta)',
                'puesto_id' => $puesto->id,
                'puesto_texto' => null,
                'puesto' => 'Colegio Central',
                'mesa' => '1',
                'barrio_id' => $barrio->id,
                'barrio_texto' => null,
                'barrio' => 'Centro',
                'lider' => ['id' => $lider->id, 'codigo' => 'L-001', 'nombre' => 'Ana Pérez'],
                'estado' => 'activo',
                'motivo' => null,
                'creado' => $referido->creado_en->toIso8601String(),
                'duplicado' => true,
                'otros' => 2,
                'telefono_repetido' => false,
            ]));
    });

    it('el puesto escrito a mano se muestra como texto', function () {
        $admin = Usuario::factory()->admin()->create();
        Referido::factory()->conPuestoEscrito('Escuela Rural')->create();

        listarRegistros($admin)->assertInertia(fn (Assert $p) => $p
            ->where('filas.data.0.puesto', 'Escuela Rural')
            ->where('filas.data.0.puesto_id', null));
    });

    it('el líder ve su registro marcado como duplicado, sin datos del otro', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create(['cedula' => '100']);
        Referido::factory()->de(Usuario::factory()->lider()->create(['codigo' => 'L-077']))->create(['cedula' => '100']);

        $respuesta = listarRegistros($lider)->assertInertia(fn (Assert $p) => $p
            ->has('filas.data', 1)
            ->where('filas.data.0.duplicado', true)
            ->missing('filas.data.0.otros'));

        expect((string) $respuesta->getContent())->not->toContain('L-077');
    });

    it('un registro sin otra fila activa con su cédula no es duplicado', function () {
        $admin = Usuario::factory()->admin()->create();
        Referido::factory()->create(['cedula' => '200']);
        Referido::factory()->descartado()->create(['cedula' => '200']);

        listarRegistros($admin, ['estado' => 'activo'])->assertInertia(fn (Assert $p) => $p
            ->has('filas.data', 1)
            ->where('filas.data.0.duplicado', false)
            ->where('filas.data.0.otros', 0));
    });

    it('un descartado no es duplicado por la fila activa de su mismo líder', function () {
        $admin = Usuario::factory()->admin()->create();
        $lider = Usuario::factory()->lider()->create();
        $otro = Usuario::factory()->lider()->create();
        $descartado = Referido::factory()->de($lider)->descartado()->create(['cedula' => '300']);
        Referido::factory()->de($lider)->create(['cedula' => '300']);

        listarRegistros($admin, ['estado' => 'descartado'])->assertInertia(fn (Assert $p) => $p
            ->where('filas.data.0.id', $descartado->id)
            ->where('filas.data.0.duplicado', false)
            ->where('filas.data.0.otros', 0));
        expect(idsListados(listarRegistros($admin, ['estado' => 'todos', 'duplicados' => 1])))->toBe([]);

        // Otro líder con la misma persona sí la vuelve duplicada.
        Referido::factory()->de($otro)->create(['cedula' => '300']);

        listarRegistros($admin, ['estado' => 'descartado'])->assertInertia(fn (Assert $p) => $p
            ->where('filas.data.0.duplicado', true)
            ->where('filas.data.0.otros', 1));
    });
});

describe('RF-REF-05 Paginación', function () {
    it('pagina de a 50, del más nuevo al más viejo', function () {
        $admin = Usuario::factory()->admin()->create();
        $lider = Usuario::factory()->lider()->create();
        $referidos = Referido::factory()->count(51)->de($lider)->create();

        listarRegistros($admin)->assertInertia(fn (Assert $p) => $p
            ->has('filas.data', 50)
            ->where('filas.total', 51)
            ->where('filas.per_page', 50)
            ->where('filas.current_page', 1)
            ->where('filas.data.0.id', $referidos->last()?->id));

        listarRegistros($admin, ['pagina' => 2])->assertInertia(fn (Assert $p) => $p
            ->has('filas.data', 1)
            ->where('filas.current_page', 2)
            ->where('filas.data.0.id', $referidos->first()?->id));
    });

    it('una página que ya no existe lleva a la última', function () {
        $caso = ingresarComo(Usuario::factory()->admin()->create());
        Referido::factory()->count(51)->sinMesa()->create();

        $caso->get(route('referidos.index', ['sin_mesa' => 1, 'pagina' => 5]))
            ->assertRedirect(route('referidos.index', ['sin_mesa' => 1, 'pagina' => 2]));
        $caso->get(route('referidos.index', ['pagina' => 9]))
            ->assertRedirect(route('referidos.index', ['pagina' => 2]));

        // Lo guardado en la sesión también se corrige: volver no repite la página vacía.
        Referido::query()->limit(10)->delete();
        $caso->get(route('referidos.index', ['pagina' => 2]))->assertRedirect(route('referidos.index'));
        $caso->get(route('referidos.index'))->assertOk();
    });

    it('los enlaces de página conservan los filtros', function () {
        $admin = Usuario::factory()->admin()->create();
        Referido::factory()->count(51)->sinMesa()->create();

        listarRegistros($admin, ['sin_mesa' => 1])->assertInertia(fn (Assert $p) => $p
            ->where('filas.next_page_url', fn (string $url) => str_contains($url, 'sin_mesa=1') && str_contains($url, 'pagina=2')));
    });
});

describe('RF-REF-05 Filtros', function () {
    it('busca por nombre, cédula o teléfono, con % y _ como texto', function () {
        $admin = Usuario::factory()->admin()->create();
        $ana = Referido::factory()->create(['nombre_completo' => 'Ana 100% Gil', 'cedula' => '555', 'telefono' => '3110000000']);
        $beto = Referido::factory()->create(['nombre_completo' => 'Beto Ruiz', 'cedula' => '98765', 'telefono' => '3229999999']);
        $ciro = Referido::factory()->create(['nombre_completo' => 'Ciro Díaz', 'cedula' => '1100', 'telefono' => '3001112222']);

        expect(idsListados(listarRegistros($admin, ['q' => 'beto'])))->toBe([$beto->id])
            ->and(idsListados(listarRegistros($admin, ['q' => '9876'])))->toBe([$beto->id])
            ->and(idsListados(listarRegistros($admin, ['q' => '3001112'])))->toBe([$ciro->id])
            ->and(idsListados(listarRegistros($admin, ['q' => '100%'])))->toBe([$ana->id])
            ->and(idsListados(listarRegistros($admin, ['q' => '100'])))->toBe([$ciro->id, $ana->id])
            ->and(idsListados(listarRegistros($admin, ['q' => 'C_ro'])))->toBe([]);
    });

    it('busca cédulas y teléfonos escritos con puntos, espacios, guiones o indicativo', function () {
        $admin = Usuario::factory()->admin()->create();
        $ana = Referido::factory()->create(['nombre_completo' => 'Ana Gil', 'cedula' => '1234567', 'telefono' => '3110000000']);
        $beto = Referido::factory()->create(['nombre_completo' => 'Beto Ruiz', 'cedula' => '98765', 'telefono' => '3009876543']);

        expect(idsListados(listarRegistros($admin, ['q' => '1.234.567'])))->toBe([$ana->id])
            ->and(idsListados(listarRegistros($admin, ['q' => '01.234'])))->toBe([$ana->id])
            ->and(idsListados(listarRegistros($admin, ['q' => '+57 300 987 6543'])))->toBe([$beto->id])
            ->and(idsListados(listarRegistros($admin, ['q' => '(300) 987-65'])))->toBe([$beto->id])
            ->and(idsListados(listarRegistros($admin, ['q' => 'Gil 123'])))->toBe([]);
    });

    it('filtra por municipio, barrio, puesto, sin mesa y duplicados, y los combina', function () {
        $admin = Usuario::factory()->admin()->create();
        $puesto = Puesto::factory()->create(['municipio_id' => sanMartin()->id]);
        $barrio = Barrio::factory()->create();
        $enGranada = Referido::factory()->create(['municipio_id' => granada()->id]);
        $enPuesto = Referido::factory()->create(['municipio_id' => sanMartin()->id, 'puesto_id' => $puesto->id, 'barrio_id' => $barrio->id]);
        $sinMesa = Referido::factory()->sinMesa()->create(['barrio_id' => $barrio->id]);
        $dup1 = Referido::factory()->create(['cedula' => '100']);
        $dup2 = Referido::factory()->sinMesa()->create(['cedula' => '100']);

        expect(idsListados(listarRegistros($admin, ['municipio' => granada()->id])))->toBe([$enGranada->id])
            ->and(idsListados(listarRegistros($admin, ['puesto' => $puesto->id])))->toBe([$enPuesto->id])
            ->and(idsListados(listarRegistros($admin, ['barrio' => $barrio->id])))->toBe([$sinMesa->id, $enPuesto->id])
            ->and(idsListados(listarRegistros($admin, ['sin_mesa' => 1])))->toBe([$dup2->id, $sinMesa->id])
            ->and(idsListados(listarRegistros($admin, ['duplicados' => 1])))->toBe([$dup2->id, $dup1->id])
            ->and(idsListados(listarRegistros($admin, ['duplicados' => 1, 'sin_mesa' => 1])))->toBe([$dup2->id]);
    });

    it('el supervisor filtra por líder y por estado; por defecto, solo activos', function () {
        $u = escenarioRegistros();
        $descartado = Referido::factory()->de($u['l1'])->descartado()->create();
        $activosL1 = idsDesc(Referido::query()->where('lider_id', $u['l1']->id)->activos()->get());

        expect(idsListados(listarRegistros($u['c1'], ['lider' => $u['l1']->id])))->toBe($activosL1)
            ->and(idsListados(listarRegistros($u['c1'], ['lider' => $u['l1']->id, 'estado' => 'descartado'])))->toBe([$descartado->id])
            ->and(idsListados(listarRegistros($u['c1'], ['lider' => $u['l1']->id, 'estado' => 'todos'])))->toBe([$descartado->id, ...$activosL1])
            ->and(idsListados(listarRegistros($u['c1'], ['lider' => $u['l3']->id])))->toBe([]);
    });

    it('el líder siempre ve solo activos y no filtra por líder', function () {
        $u = escenarioRegistros();
        Referido::factory()->de($u['l1'])->descartado()->create();
        $activos = idsDesc(Referido::query()->where('lider_id', $u['l1']->id)->activos()->get());

        expect(idsListados(listarRegistros($u['l1'], ['estado' => 'todos'])))->toBe($activos)
            ->and(idsListados(listarRegistros($u['l1'], ['estado' => 'descartado'])))->toBe($activos)
            ->and(idsListados(listarRegistros($u['l1'], ['lider' => $u['l2']->id])))->toBe($activos);
    });

    it('el administrador filtra por coordinador (él y sus líderes); el coordinador no', function () {
        $u = escenarioRegistros();
        Referido::factory()->de($u['c1'])->create();
        $deC1 = idsDesc(Referido::query()->whereIn('lider_id', [$u['c1']->id, $u['l1']->id, $u['l2']->id])->get());

        expect(idsListados(listarRegistros($u['admin'], ['coordinador' => $u['c1']->id])))->toBe($deC1)
            ->and(idsListados(listarRegistros($u['c2'], ['coordinador' => $u['c1']->id])))
            ->toBe(idsDesc(Referido::query()->where('lider_id', $u['l3']->id)->get()));
    });

    it('ignora los valores que no corresponden', function () {
        $u = escenarioRegistros();
        $todos = idsDesc(Referido::all());

        expect(idsListados(listarRegistros($u['admin'], [
            'municipio' => 'abc', 'barrio' => '-1', 'puesto' => '1.5', 'lider' => 'x',
            'coordinador' => ['9'], 'estado' => 'otro', 'sin_mesa' => 'quizá', 'q' => ['a'],
        ])))->toBe($todos);
    });

    it('devuelve los filtros aplicados', function () {
        $u = escenarioRegistros();

        listarRegistros($u['c1'], ['q' => '  ana  ', 'municipio' => '5', 'estado' => 'todos', 'coordinador' => '9', 'sin_mesa' => '1'])
            ->assertInertia(fn (Assert $p) => $p->where('filtros', [
                'q' => 'ana', 'municipio' => 5, 'barrio' => null, 'puesto' => null, 'sin_mesa' => true, 'duplicados' => false, 'telefono_repetido' => false,
                'lider' => null, 'estado' => 'todos', 'coordinador' => null,
            ]));
    });
});

describe('RF-REF-05 Búsqueda', function () {
    it('corta la búsqueda a 60 caracteres, como el sistema base', function () {
        $u = escenarioRegistros();

        listarRegistros($u['c1'], ['q' => str_repeat('a', 80)])
            ->assertInertia(fn (Assert $p) => $p->where('filtros.q', str_repeat('a', 60)));
    });
});

describe('RF-REF-05 Filtros guardados en la sesión', function () {
    it('al volver sin filtros, lleva al último listado filtrado', function () {
        $caso = ingresarComo(Usuario::factory()->lider()->create());

        $caso->get(route('referidos.index', ['sin_mesa' => 1, 'q' => 'ana']))->assertOk();
        $caso->get(route('referidos.index'))->assertRedirect(route('referidos.index', ['q' => 'ana', 'sin_mesa' => 1]));
    });

    it('limpiar borra los filtros guardados', function () {
        $caso = ingresarComo(Usuario::factory()->lider()->create());

        $caso->get(route('referidos.index', ['sin_mesa' => 1]))->assertOk();
        $caso->get(route('referidos.index', ['limpiar' => 1]))->assertRedirect(route('referidos.index'));
        $caso->get(route('referidos.index'))->assertOk();
    });

    it('solo guarda filtros válidos', function () {
        $caso = ingresarComo(Usuario::factory()->lider()->create());

        // estado no aplica al líder y el municipio no es un número: no queda nada que recordar.
        $caso->get(route('referidos.index', ['municipio' => 'abc', 'estado' => 'todos']))->assertOk();
        $caso->get(route('referidos.index'))->assertOk();
    });
});

describe('RF-REF-11 Catálogos de Registros', function () {
    it('trae los municipios usados, los barrios y los puestos', function () {
        $admin = Usuario::factory()->admin()->create();
        $puesto = Puesto::factory()->create(['municipio_id' => granada()->id]);
        Referido::factory()->conPuestoEscrito()->create(['municipio_id' => sanMartin()->id]);
        Municipio::factory()->create(['departamento' => 'Meta', 'nombre' => 'Sin uso']);
        Barrio::factory()->inactivo()->create(['nombre' => 'Viejo']);

        listarRegistros($admin)->assertInertia(fn (Assert $p) => $p
            ->where('catalogos.municipios', fn (Collection $m) => $m->pluck('nombre')->all() === ['Granada', 'San Martín'])
            ->where('catalogos.puestos', fn (Collection $puestos) => $puestos->pluck('id')->contains($puesto->id))
            ->where('catalogos.barrios', fn (Collection $barrios) => $barrios->pluck('nombre')->contains('Viejo')));
    });

    it('el coordinador recibe los líderes de su alcance, sin testigos, encuestadores ni soporte', function () {
        $u = escenarioRegistros();
        Usuario::factory()->testigo()->create();
        Usuario::factory()->encuestador()->create();
        Usuario::factory()->soporte()->create();

        listarRegistros($u['c1'])->assertInertia(fn (Assert $p) => $p
            ->where('catalogos.lideres', fn (Collection $l) => $l->pluck('codigo')->all() === ['C-001', 'L-001', 'L-002'])
            ->where('catalogos.coordinadores', []));

        listarRegistros($u['admin'])->assertInertia(fn (Assert $p) => $p
            ->where('catalogos.lideres', fn (Collection $l) => $l->pluck('codigo')->all() === ['A-001', 'C-001', 'C-002', 'L-001', 'L-002', 'L-003'])
            ->where('catalogos.coordinadores', fn (Collection $c) => $c->pluck('codigo')->all() === ['C-001', 'C-002']));
    });

    it('la lista completa de municipios para editar solo llega cuando se pide', function () {
        $admin = Usuario::factory()->admin()->create();
        sanMartin();
        granada();
        Municipio::factory()->create(['departamento' => 'Antioquia', 'nombre' => 'Ábrego']);

        listarRegistros($admin)->assertInertia(fn (Assert $p) => $p
            ->missing('municipios')
            ->reloadOnly('municipios', fn (Assert $recarga) => $recarga->where(
                'municipios',
                fn (Collection $m) => $m->map(fn (array $x) => "{$x['departamento']}/{$x['nombre']}")->all()
                    === ['Antioquia/Ábrego', 'Meta/Granada', 'Meta/San Martín'],
            )));
    });

    it('el líder no recibe líderes ni coordinadores', function () {
        $u = escenarioRegistros();

        listarRegistros($u['l1'])->assertInertia(fn (Assert $p) => $p
            ->where('catalogos.lideres', [])
            ->where('catalogos.coordinadores', []));
    });
});
