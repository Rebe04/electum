<?php

declare(strict_types=1);

use App\Support\Mapas;
use App\Support\Mapas\Trazado;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Rectángulo en longitud y latitud, como anillo cerrado de GeoJSON.
 *
 * @return list<list<array{float, float}>>
 */
function rectanguloGeo(float $oeste, float $sur, float $este, float $norte): array
{
    return [[[$oeste, $sur], [$este, $sur], [$este, $norte], [$oeste, $norte], [$oeste, $sur]]];
}

/**
 * @param  list<array{0: string|null, 1: array<mixed>, 2?: string}>  $zonas  nombre, coordenadas, tipo
 * @return array<string, mixed>
 */
function capaGeo(array $zonas, string $propiedad = 'NOMBRE_VER'): array
{
    return [
        'type' => 'FeatureCollection',
        'features' => array_map(fn (array $z): array => [
            'type' => 'Feature',
            'properties' => $z[0] === null ? ['OTRA' => 'x'] : [$propiedad => $z[0]],
            'geometry' => ['type' => $z[2] ?? 'Polygon', 'coordinates' => $z[1]],
        ], $zonas),
    ];
}

/**
 * Carpeta de mapas temporal (la que usa la aplicación) y otra para los GeoJSON de entrada.
 *
 * @return array{mapas: string, entrada: string}
 */
function carpetasDeImportacion(): array
{
    $base = sys_get_temp_dir().'/importar-'.Str::random(8);
    File::ensureDirectoryExists("{$base}/geo");
    File::ensureDirectoryExists("{$base}/entrada");
    app()->instance(Mapas::class, new Mapas("{$base}/geo"));
    carpetasTemporales($base);

    return ['mapas' => "{$base}/geo", 'entrada' => "{$base}/entrada"];
}

/** Recuerda las carpetas creadas; sin argumento, las borra. */
function carpetasTemporales(?string $nueva = null): void
{
    static $creadas = [];

    if ($nueva !== null) {
        $creadas[] = $nueva;

        return;
    }

    array_map(fn (string $carpeta) => File::deleteDirectory($carpeta), $creadas);
    $creadas = [];
}

/** @param  array<string, mixed>  $datos */
function guardarGeo(string $carpeta, string $nombre, array $datos): string
{
    File::put("{$carpeta}/{$nombre}", (string) json_encode($datos));

    return "{$carpeta}/{$nombre}";
}

/** Veredas de San Martín de prueba: La Castañeda, Llano Grande en dos partes y la zona urbana. */
/** @return array{veredas: string, barrios: string, borde: string} */
function capasSanMartin(string $entrada): array
{
    return [
        'veredas' => guardarGeo($entrada, 'veredas.geojson', capaGeo([
            ['La Castañeda', rectanguloGeo(-73.80, 3.60, -73.70, 3.70)],
            ['Llano Grande', rectanguloGeo(-73.70, 3.60, -73.60, 3.65)],
            ['Llano Grande', rectanguloGeo(-73.70, 3.66, -73.60, 3.70)],
            ['Zona urbana', rectanguloGeo(-73.66, 3.650, -73.64, 3.655)],
            [null, rectanguloGeo(-73.79, 3.61, -73.78, 3.62)],
        ])),
        'barrios' => guardarGeo($entrada, 'barrios.geojson', capaGeo([
            ['El Prado', rectanguloGeo(-73.660, 3.650, -73.650, 3.655)],
            ['Centro', [rectanguloGeo(-73.650, 3.650, -73.645, 3.655), rectanguloGeo(-73.644, 3.650, -73.640, 3.655)], 'MultiPolygon'],
        ], 'NOMBRE_BAR')),
        'borde' => guardarGeo($entrada, 'limite.geojson', capaGeo([
            ['San Martín', rectanguloGeo(-73.80, 3.60, -73.60, 3.70)],
        ], 'MPIO')),
    ];
}

/**
 * @param  array<string, mixed>  $parametros
 * @return array{int, string}
 */
function importarMapa(array $parametros): array
{
    $codigo = Artisan::call('mapas:importar', $parametros);

    return [$codigo, Artisan::output()];
}

/**
 * Todos los trazados de un nivel, con el borde y el casco.
 *
 * @param  array<string, mixed>  $nivel
 * @return list<string>
 */
function trazadosDe(array $nivel): array
{
    return [
        ...array_column($nivel['zonas'], 'trazado'),
        ...(isset($nivel['borde']) ? [$nivel['borde']] : []),
        ...(isset($nivel['casco']) ? [$nivel['casco']['trazado']] : []),
    ];
}

beforeEach(function () {
    sanMartin();
    granada();
});

afterEach(fn () => carpetasTemporales());

describe('RF-MAP-04 · mapas:importar (doc 04 §7.6)', function () {
    it('genera un archivo de municipio que pasa mapas:validar', function () {
        ['mapas' => $mapas, 'entrada' => $entrada] = carpetasDeImportacion();
        $capas = capasSanMartin($entrada);

        [$codigo, $salida] = importarMapa([
            'departamento' => 'Meta', 'municipio' => 'San Martín',
            '--veredas' => $capas['veredas'], '--barrios' => $capas['barrios'], '--borde' => $capas['borde'],
            '--nombre' => 'NOMBRE_VER', '--nombre-barrios' => 'NOMBRE_BAR', '--casco' => 'Zona urbana',
            '--fuente' => 'IGAC, cartografía 1:25.000',
        ]);

        expect($codigo)->toBe(0, $salida)
            ->and($salida)->toContain('Veredas: 2 zonas, 1 parte(s) unida(s).')
            ->toContain('Casco urbano: "Zona urbana".')
            ->toContain('Barrios: 2 zonas.')
            ->toContain('1 geometría(s) sin nombre o descartada(s).')
            ->toContain('meta/san-martin.json: sin problemas.');

        $mapa = json_decode((string) file_get_contents("{$mapas}/meta/san-martin.json"), true);
        $veredas = $mapa['veredas'];

        expect($mapa['formato'])->toBe(1)
            ->and($veredas['fuente'])->toBe('IGAC, cartografía 1:25.000')
            ->and(array_column($veredas['zonas'], 'nombre'))->toBe(['La Castañeda', 'Llano Grande'])
            ->and(substr_count($veredas['zonas'][1]['trazado'], 'M'))->toBe(2)
            ->and($veredas['casco']['trazado'])->toStartWith('M')
            ->and($veredas['lienzo'])->toContain(1600)
            ->and(array_column($mapa['barrios']['zonas'], 'nombre'))->toBe(['El Prado', 'Centro'])
            ->and(substr_count($mapa['barrios']['zonas'][1]['trazado'], 'M'))->toBe(2);

        foreach (['veredas', 'barrios'] as $clave) {
            [$ancho, $alto] = $mapa[$clave]['lienzo'];

            foreach (trazadosDe($mapa[$clave]) as $trazado) {
                expect(Trazado::leer($trazado)->dentroDe($ancho, $alto))->toBeTrue();
            }

            foreach ($mapa[$clave]['zonas'] as $zona) {
                expect(Trazado::leer($zona['trazado'])->contiene(...$zona['rotulo']))->toBeTrue($zona['nombre']);
            }
        }
    });

    it('el lado mayor se cambia con --lado', function () {
        ['mapas' => $mapas, 'entrada' => $entrada] = carpetasDeImportacion();
        $capas = capasSanMartin($entrada);

        [$codigo] = importarMapa([
            'departamento' => 'Meta', 'municipio' => 'San Martín', '--veredas' => $capas['veredas'],
            '--borde' => $capas['borde'], '--nombre' => 'NOMBRE_VER', '--casco' => 'Zona urbana',
            '--fuente' => 'Prueba', '--lado' => '900',
        ]);

        $mapa = json_decode((string) file_get_contents("{$mapas}/meta/san-martin.json"), true);

        expect($codigo)->toBe(0)
            ->and($mapa['veredas']['lienzo'])->toContain(900)
            ->and($mapa)->not->toHaveKey('barrios');
    });

    it('rechaza un GeoJSON sin la propiedad del nombre', function () {
        ['mapas' => $mapas, 'entrada' => $entrada] = carpetasDeImportacion();
        $capas = capasSanMartin($entrada);

        [$codigo, $salida] = importarMapa([
            'departamento' => 'Meta', 'municipio' => 'San Martín', '--veredas' => $capas['veredas'],
            '--borde' => $capas['borde'], '--nombre' => 'NOMBRE_X', '--fuente' => 'Prueba',
        ]);

        expect($codigo)->toBe(1)
            ->and($salida)->toContain('Ninguna geometría de veredas.geojson tiene la propiedad "NOMBRE_X".')
            ->and(File::exists("{$mapas}/meta/san-martin.json"))->toBeFalse();
    });

    it('no reemplaza un archivo existente sin --forzar', function () {
        ['mapas' => $mapas, 'entrada' => $entrada] = carpetasDeImportacion();
        $capas = capasSanMartin($entrada);
        File::ensureDirectoryExists("{$mapas}/meta");
        File::put("{$mapas}/meta/san-martin.json", '{"anterior": true}');
        $parametros = [
            'departamento' => 'Meta', 'municipio' => 'San Martín', '--veredas' => $capas['veredas'],
            '--borde' => $capas['borde'], '--nombre' => 'NOMBRE_VER', '--casco' => 'Zona urbana', '--fuente' => 'Prueba',
        ];

        [$codigo, $salida] = importarMapa($parametros);

        expect($codigo)->toBe(1)
            ->and($salida)->toContain('Ya existe meta/san-martin.json. Use --forzar para reemplazarlo.')
            ->and(File::get("{$mapas}/meta/san-martin.json"))->toBe('{"anterior": true}');

        [$codigo] = importarMapa([...$parametros, '--forzar' => true]);

        expect($codigo)->toBe(0)
            ->and(File::get("{$mapas}/meta/san-martin.json"))->toContain('"Llano Grande"');
    });

    it('pide el borde si hay veredas, un casco que exista y un municipio de la tabla', function (array $cambios, string $problema) {
        ['entrada' => $entrada] = carpetasDeImportacion();
        $capas = capasSanMartin($entrada);

        [$codigo, $salida] = importarMapa([
            'departamento' => 'Meta', 'municipio' => 'San Martín', '--veredas' => $capas['veredas'],
            '--borde' => $capas['borde'], '--nombre' => 'NOMBRE_VER', '--casco' => 'Zona urbana', '--fuente' => 'Prueba',
            ...$cambios,
        ]);

        expect($codigo)->toBe(1)->and($salida)->toContain($problema);
    })->with([
        'sin borde' => [['--borde' => null], 'Con veredas, --borde es obligatorio.'],
        'casco inexistente' => [['--casco' => 'Cabecera'], 'No hay ninguna zona "Cabecera" en veredas.geojson para el casco urbano.'],
        'municipio inexistente' => [['municipio' => 'Villa Inventada'], 'El municipio "Meta/Villa Inventada" no existe en la tabla de municipios.'],
        'sin fuente' => [['--fuente' => null], 'Falta --fuente.'],
        'archivo que no existe' => [['--veredas' => '/no/existe.geojson'], 'No se encontró el archivo /no/existe.geojson.'],
    ]);

    it('un casco tan pequeño que no deja forma en el lienzo es un error claro', function () {
        ['entrada' => $entrada] = carpetasDeImportacion();
        $capas = capasSanMartin($entrada);
        $veredas = guardarGeo($entrada, 'veredas-chicas.geojson', capaGeo([
            ['La Castañeda', rectanguloGeo(-73.80, 3.60, -73.70, 3.70)],
            ['Zona urbana', rectanguloGeo(-73.75, 3.65, -73.749999, 3.650001)],
        ]));

        [$codigo, $salida] = importarMapa([
            'departamento' => 'Meta', 'municipio' => 'San Martín', '--veredas' => $veredas,
            '--borde' => $capas['borde'], '--nombre' => 'NOMBRE_VER', '--casco' => 'Zona urbana', '--fuente' => 'Prueba',
        ]);

        expect($codigo)->toBe(1)
            ->and($salida)->toContain('La zona "Zona urbana" es tan pequeña que no queda forma en el lienzo: aumente --lado.');
    });

    it('importa el departamento por municipios', function () {
        ['mapas' => $mapas, 'entrada' => $entrada] = carpetasDeImportacion();
        $municipios = guardarGeo($entrada, 'mgn.geojson', capaGeo([
            ['San Martín', rectanguloGeo(-73.8, 3.2, -73.0, 3.8)],
            ['Granada', rectanguloGeo(-73.9, 3.4, -73.8, 3.6)],
        ], 'MPIO_CNMBR'));

        [$codigo, $salida] = importarMapa([
            'departamento' => 'Meta', '--municipios' => $municipios, '--nombre' => 'MPIO_CNMBR', '--fuente' => 'DANE — MGN',
        ]);

        $mapa = json_decode((string) file_get_contents("{$mapas}/meta.json"), true);

        expect($codigo)->toBe(0, $salida)
            ->and($salida)->toContain('Municipios: 2 zonas.')->toContain('meta.json: sin problemas.')
            ->and($mapa)->toMatchArray(['formato' => 1, 'departamento' => 'Meta', 'fuente' => 'DANE — MGN'])
            ->and(array_column($mapa['zonas'], 'nombre'))->toBe(['San Martín', 'Granada']);
    });
});
