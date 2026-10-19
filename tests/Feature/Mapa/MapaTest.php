<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use App\Support\Mapas;
use App\Support\MunicipioPredeterminado;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Registros activos de un líder en los barrios dados (nombre ⇒ cantidad), en el municipio
 * predeterminado (RN-13).
 *
 * @param  array<string, int>  $porBarrio
 */
function referidosEnBarrios(Usuario $lider, array $porBarrio): void
{
    $municipio = MunicipioPredeterminado::id();

    foreach ($porBarrio as $nombre => $cantidad) {
        $barrio = Barrio::query()->firstOrCreate(['nombre' => $nombre, 'municipio_id' => $municipio]);
        Referido::factory()->count($cantidad)->de($lider)->create(['barrio_id' => $barrio->id, 'municipio_id' => $municipio]);
    }
}

/**
 * Props de la página del mapa para el usuario, con la consulta dada.
 *
 * @param  array<string, int|string>  $consulta
 * @return array<string, mixed>
 */
function propsDelMapa(Usuario $quien, array $consulta = []): array
{
    $props = [];

    ingresarComo($quien)->get(route('mapa.index', $consulta))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $page->component('Mapa/Index');
            $props = $page->toArray()['props'];
        });

    return $props;
}

// El municipio predeterminado de las pruebas (RN-13) existe siempre.
beforeEach(fn () => sanMartin());

describe('RF-MAP-01 · Acceso, alcance y filtros', function () {
    it('el administrador ve el mapa de toda la campaña y el coordinador solo el de su equipo', function () {
        $e = escenarioInformes();

        $admin = propsDelMapa($e['usuarios']['A-001']);
        expect($admin['datos']['total'])->toBe(6)
            ->and($admin['datos']['municipios'])->toBe([
                ['departamento' => 'Meta', 'municipio' => 'San Martín', 'referidos' => 4],
                ['departamento' => 'Meta', 'municipio' => 'Granada', 'referidos' => 2],
            ]);

        $coordinador = propsDelMapa($e['usuarios']['C-001']);
        expect($coordinador['datos']['total'])->toBe(4)
            ->and($coordinador['datos']['municipios'])->toBe([
                ['departamento' => 'Meta', 'municipio' => 'San Martín', 'referidos' => 4],
            ])
            ->and($coordinador['coordinadores'])->toBe([])
            ->and(array_column($coordinador['lideres'], 'codigo'))->toBe(['C-001', 'L-001', 'L-002', 'L-004']);
    });

    it('el líder, el testigo y el encuestador no ven el mapa (403)', function (string $estado) {
        $usuario = Usuario::factory()->{$estado}()->create();

        ingresarComo($usuario)->get(route('mapa.index'))->assertForbidden();
    })->with(['lider', 'testigo', 'encuestador']);

    it('filtra por coordinador (con sus líderes) y por líder', function () {
        $e = escenarioInformes();
        $u = $e['usuarios'];

        expect(propsDelMapa($u['A-001'], ['coordinador' => $u['C-002']->id])['datos']['total'])->toBe(2)
            ->and(propsDelMapa($u['A-001'], ['coordinador' => $u['C-001']->id, 'lider' => $u['L-001']->id])['datos']['total'])->toBe(2)
            ->and(propsDelMapa($u['C-001'], ['lider' => $u['L-002']->id])['datos']['total'])->toBe(1);

        $filtrado = propsDelMapa($u['A-001'], ['coordinador' => $u['C-002']->id]);
        expect($filtrado['filtros'])->toBe(['coordinador' => $u['C-002']->id, 'lider' => null])
            ->and(array_column($filtrado['lideres'], 'codigo'))->toBe(['C-002', 'L-003']);
    });

    it('un coordinador o líder fuera del alcance responde como inexistente (404)', function () {
        $e = escenarioInformes();
        $u = $e['usuarios'];

        ingresarComo($u['C-001'])->get(route('mapa.index', ['lider' => $u['L-003']->id]))->assertNotFound();
        ingresarComo($u['A-001'])->get(route('mapa.index', ['coordinador' => $u['L-001']->id]))->assertNotFound();
        ingresarComo($u['A-001'])->get(route('mapa.index', ['coordinador' => $u['C-001']->id, 'lider' => $u['L-003']->id]))->assertNotFound();
        ingresarComo($u['A-001'])->get(route('mapa.index', ['lider' => Usuario::factory()->testigo()->create()->id]))->assertNotFound();
        ingresarComo($u['A-001'])->get(route('mapa.index', ['lider' => 999999]))->assertNotFound();
    });

    it('el coordinador no filtra por coordinador y un valor que no es entero positivo se ignora', function () {
        $e = escenarioInformes();
        $u = $e['usuarios'];

        expect(propsDelMapa($u['C-001'], ['coordinador' => $u['C-002']->id])['datos']['total'])->toBe(4)
            ->and(propsDelMapa($u['A-001'], ['lider' => 'abc', 'coordinador' => '-3'])['datos']['total'])->toBe(6);
    });

    it('el soporte ve el mapa del administrador y no aparece entre los líderes', function () {
        escenarioInformes();
        $soporte = Usuario::factory()->soporte()->create();

        $props = propsDelMapa($soporte);

        expect($props['datos']['total'])->toBe(6)
            ->and(array_column($props['lideres'], 'codigo'))->not->toContain($soporte->codigo)
            ->and(array_column($props['coordinadores'], 'codigo'))->toBe(['C-001', 'C-002']);
    });
});

describe('RF-MAP-02 · Datos', function () {
    it('solo cuentan los referidos activos; puestos del municipio predeterminado y no ubicados (escenario I)', function () {
        $e = escenarioInformes();

        $datos = propsDelMapa($e['usuarios']['A-001'])['datos'];

        expect($datos['puestos'])->toBe([['puesto' => 'Colegio Central', 'referidos' => 4]])
            ->and($datos['barrios'])->toBe([])
            ->and($datos['veredas'])->toBe([])
            ->and($datos['casco'])->toBe(0)
            ->and($datos['no_ubicados'])->toBe(['total' => 2, 'nombres' => ['Centro', 'La Esperanza']]);
    });

    it('los puestos comparan el municipio por id y agrupan sin distinguir mayúsculas', function () {
        $lider = Usuario::factory()->lider()->create();
        $otroSanMartin = Municipio::query()->create(['departamento' => 'Antioquia', 'nombre' => 'San Martín']);
        $colegio = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id]);

        Referido::factory()->count(2)->de($lider)->create(['municipio_id' => sanMartin()->id, 'puesto_id' => $colegio->id, 'puesto_texto' => null]);
        Referido::factory()->de($lider)->create(['municipio_id' => sanMartin()->id, 'puesto_id' => null, 'puesto_texto' => 'Escuela Rural']);
        Referido::factory()->de($lider)->create(['municipio_id' => sanMartin()->id, 'puesto_id' => null, 'puesto_texto' => 'escuela rural']);
        Referido::factory()->de($lider)->create(['municipio_id' => sanMartin()->id, 'puesto_id' => null, 'puesto_texto' => 'Escuela Rural']);
        Referido::factory()->count(5)->de($lider)->create(['municipio_id' => $otroSanMartin->id, 'puesto_id' => null, 'puesto_texto' => 'Otro puesto']);

        $datos = propsDelMapa(Usuario::factory()->admin()->create())['datos'];

        expect($datos['puestos'])->toBe([
            ['puesto' => 'Escuela Rural', 'referidos' => 3],
            ['puesto' => 'Colegio Central', 'referidos' => 2],
        ])->and($datos['municipios'][0])->toBe(['departamento' => 'Antioquia', 'municipio' => 'San Martín', 'referidos' => 5]);
    });

    it('a lo más 10 puestos, de mayor a menor', function () {
        $lider = Usuario::factory()->lider()->create();
        foreach (range(1, 12) as $n) {
            Referido::factory()->count($n)->de($lider)->create(['municipio_id' => sanMartin()->id, 'puesto_id' => null, 'puesto_texto' => "Puesto {$n}"]);
        }

        $puestos = propsDelMapa(Usuario::factory()->admin()->create())['datos']['puestos'];

        expect($puestos)->toHaveCount(10)
            ->and($puestos[0])->toBe(['puesto' => 'Puesto 12', 'referidos' => 12])
            ->and($puestos[9])->toBe(['puesto' => 'Puesto 3', 'referidos' => 3]);
    });

    it('D-7: varias entradas de la lista en la misma zona se suman y un líder cuenta una vez', function () {
        $coordinador = Usuario::factory()->coordinador()->create();
        $ana = Usuario::factory()->lider($coordinador)->create();
        $beto = Usuario::factory()->lider($coordinador)->create();

        referidosEnBarrios($ana, ['El Prado' => 2, 'Barrio El Prado' => 1, 'Vereda La Castañeda' => 1]);
        referidosEnBarrios($beto, ['B. El Prado' => 1, 'Cuarto Centenario' => 3, 'Barrio Inventado' => 2]);
        Referido::factory()->de($beto)->descartado()->create(['barrio_id' => Barrio::query()->where('nombre', 'El Prado')->value('id')]);

        $datos = propsDelMapa($coordinador)['datos'];

        expect($datos['barrios'])->toBe([
            ['nombre' => 'El Prado', 'referidos' => 4, 'lideres' => 2],
            ['nombre' => 'IV Centenario', 'referidos' => 3, 'lideres' => 1],
        ])->and($datos['veredas'])->toBe([
            ['nombre' => 'La Castañeda', 'referidos' => 1, 'lideres' => 1],
        ])->and($datos['casco'])->toBe(7)
            ->and($datos['no_ubicados'])->toBe(['total' => 1, 'nombres' => ['Barrio Inventado']])
            ->and($datos['total'])->toBe(10);
    });

    it('solo cuentan los barrios del municipio predeterminado, también los escritos a mano', function () {
        $lider = Usuario::factory()->lider()->create();
        referidosEnBarrios($lider, ['El Prado' => 2]);
        // "El Prado" de Granada no es el de San Martín.
        $pradoDeGranada = Barrio::factory()->de(granada())->create(['nombre' => 'El Prado']);
        Referido::factory()->count(5)->de($lider)->create(['barrio_id' => $pradoDeGranada->id, 'municipio_id' => granada()->id]);
        Referido::factory()->count(3)->de($lider)->create(['barrio_id' => null, 'barrio_texto' => 'Barrio el prado', 'municipio_id' => sanMartin()->id]);
        Referido::factory()->de($lider)->create(['barrio_id' => null, 'barrio_texto' => 'El Prado', 'municipio_id' => granada()->id]);

        $datos = propsDelMapa(Usuario::factory()->admin()->create())['datos'];

        expect($datos['barrios'])->toBe([['nombre' => 'El Prado', 'referidos' => 5, 'lideres' => 1]])
            ->and($datos['no_ubicados'])->toBe(['total' => 0, 'nombres' => []]);
    });

    it('el aviso de no ubicados trae los 12 primeros nombres, de más a menos referidos', function () {
        $lider = Usuario::factory()->lider()->create();
        referidosEnBarrios($lider, collect(range(1, 14))->mapWithKeys(fn (int $n) => ["Inventado {$n}" => $n])->all());

        $noUbicados = propsDelMapa(Usuario::factory()->admin()->create())['datos']['no_ubicados'];

        expect($noUbicados['total'])->toBe(14)
            ->and($noUbicados['nombres'])->toHaveCount(12)
            ->and($noUbicados['nombres'][0])->toBe('Inventado 14');
    });
});

describe('RF-MAP-03 · Niveles', function () {
    it('con los mapas de Meta/San Martín hay tres niveles con su archivo', function () {
        $props = propsDelMapa(Usuario::factory()->admin()->create());

        expect(array_column($props['niveles'], 'clave'))->toBe(['departamento', 'veredas', 'barrios'])
            ->and(array_column($props['niveles'], 'titulo'))->toBe(['Meta por municipios', 'San Martín por veredas', 'San Martín: casco urbano'])
            ->and($props['niveles'][0]['archivo'])->toStartWith('/geo/meta.json?v=')
            ->and($props['niveles'][1]['archivo'])->toStartWith('/geo/meta/san-martin.json?v=')
            ->and($props['nivel'])->toBe('departamento')
            ->and($props['municipio'])->toBe(['departamento' => 'Meta', 'nombre' => 'San Martín']);
    });

    it('recuerda el nivel pedido en la URL; uno que no existe vuelve al primero', function () {
        $admin = Usuario::factory()->admin()->create();

        expect(propsDelMapa($admin, ['nivel' => 'barrios'])['nivel'])->toBe('barrios')
            ->and(propsDelMapa($admin, ['nivel' => 'luna'])['nivel'])->toBe('departamento');
    });
});

describe('RF-MAP-04 · Datos geográficos (D-6)', function () {
    it('un municipio predeterminado sin archivo no tiene niveles 2 y 3 ni coincidencias', function () {
        config(['campana.municipio_predeterminado' => 'Meta/Granada']);
        granada();
        $lider = Usuario::factory()->lider()->create();
        referidosEnBarrios($lider, ['El Prado' => 2]);

        $props = propsDelMapa(Usuario::factory()->admin()->create());

        expect(array_column($props['niveles'], 'clave'))->toBe(['departamento'])
            ->and($props['datos']['barrios'])->toBe([['nombre' => 'El Prado', 'referidos' => 2, 'lideres' => 1]])
            ->and($props['datos']['veredas'])->toBeNull()
            ->and($props['datos']['casco'])->toBeNull()
            ->and($props['datos']['no_ubicados'])->toBeNull();
    });

    it('sin ningún archivo no hay niveles', function () {
        $vacia = sys_get_temp_dir().'/geo-'.Str::random(8);
        File::ensureDirectoryExists($vacia);
        app()->instance(Mapas::class, new Mapas($vacia));

        try {
            expect(propsDelMapa(Usuario::factory()->admin()->create())['niveles'])->toBe([]);
        } finally {
            File::deleteDirectory($vacia);
        }
    });

    it('con un archivo de prueba para otro municipio aparecen sus niveles sin cambiar código', function () {
        config(['campana.municipio_predeterminado' => 'Meta/Granada']);
        granada();
        $carpeta = sys_get_temp_dir().'/geo-'.Str::random(8);
        File::ensureDirectoryExists("{$carpeta}/meta");
        File::put("{$carpeta}/meta/granada.json", (string) json_encode([
            'formato' => 1, 'departamento' => 'Meta', 'municipio' => 'Granada',
            'barrios' => ['fuente' => 'Prueba', 'lienzo' => [10, 10], 'zonas' => [
                ['nombre' => 'Villa Prueba', 'trazado' => 'M0,0H10V10H0Z', 'rotulo' => [5, 5]],
            ]],
        ]));
        app()->instance(Mapas::class, new Mapas($carpeta));
        referidosEnBarrios(Usuario::factory()->lider()->create(), ['Barrio Villa Prueba' => 2]);

        try {
            $props = propsDelMapa(Usuario::factory()->admin()->create());

            expect(array_column($props['niveles'], 'clave'))->toBe(['barrios'])
                ->and($props['niveles'][0]['titulo'])->toBe('Granada: casco urbano')
                ->and($props['datos']['barrios'])->toBe([['nombre' => 'Villa Prueba', 'referidos' => 2, 'lideres' => 1]])
                ->and($props['datos']['veredas'])->toBeNull();
        } finally {
            File::deleteDirectory($carpeta);
        }
    });
});
