<?php

declare(strict_types=1);

use App\Support\Mapas;
use Database\Seeders\MunicipioSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

use function Pest\Laravel\seed;

/**
 * Carpeta temporal con la forma de public/geo; las de cada prueba se borran al terminar.
 *
 * @param  bool  $borrar  borra las carpetas creadas hasta ahora en lugar de crear una
 */
function carpetaGeo(bool $borrar = false): string
{
    static $creadas = [];

    if ($borrar === true) {
        array_map(fn (string $carpeta) => File::deleteDirectory($carpeta), $creadas);
        $creadas = [];

        return '';
    }

    $carpeta = sys_get_temp_dir().'/geo-'.Str::random(8);
    File::ensureDirectoryExists("{$carpeta}/meta");
    $creadas[] = $carpeta;

    return $carpeta;
}

/**
 * Ejecuta mapas:validar y devuelve el código de salida y lo que imprimió.
 *
 * @param  array<string, string>  $argumentos
 * @return array{int, string}
 */
function validarMapas(array $argumentos = []): array
{
    $codigo = Artisan::call('mapas:validar', $argumentos);

    return [$codigo, Artisan::output()];
}

/**
 * Archivo de municipio mínimo y válido (doc 04 §7.3): dos veredas, casco, borde y dos barrios.
 *
 * @return array<string, mixed>
 */
function mapaMunicipio(): array
{
    return [
        'formato' => 1,
        'departamento' => 'Meta',
        'municipio' => 'San Martín',
        'veredas' => [
            'fuente' => 'Plano de prueba',
            'lienzo' => [100, 50],
            'borde' => 'M0,0 100,0 100,50 0,50Z',
            'casco' => ['trazado' => 'M40,10 60,10 60,30 40,30Z', 'rotulo' => [50, 20]],
            'zonas' => [
                ['nombre' => 'La Castañeda', 'trazado' => 'M0,0L40,0L40,50L0,50Z', 'rotulo' => [20, 25]],
                ['nombre' => 'Llano Grande', 'trazado' => 'M60,0 100,0 100,25 60,25Z M60,30 100,30 100,50 60,50Z', 'rotulo' => [80, 12.5]],
            ],
        ],
        'barrios' => [
            'fuente' => 'Plano de barrios de prueba',
            'nota' => 'Prueba.',
            'lienzo' => [200, 100],
            'zonas' => [
                ['nombre' => 'El Prado', 'trazado' => 'M0,0H100V100H0Z', 'rotulo' => [50, 50]],
                ['nombre' => 'IV Centenario', 'alias' => ['Cuarto Centenario'], 'trazado' => 'M100,0H200V100H100Z', 'rotulo' => [150, 50]],
            ],
        ],
    ];
}

/** @param  array<string, mixed>  $datos */
function guardarMapa(string $ruta, array $datos): string
{
    File::ensureDirectoryExists(dirname($ruta));
    File::put($ruta, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    return $ruta;
}

/** Imagen PNG de las medidas dadas, para el plano de fondo. */
/**
 * @param  int<1, max>  $ancho
 * @param  int<1, max>  $alto
 */
function planoDeFondo(string $ruta, int $ancho, int $alto): void
{
    $imagen = imagecreatetruecolor($ancho, $alto);
    imagepng($imagen, $ruta);
}

beforeEach(function () {
    sanMartin();
    granada();
});

afterEach(fn () => carpetaGeo(borrar: true));

describe('RF-MAP-04 · mapas:validar', function () {
    it('pasa con todos los archivos de public/geo', function () {
        seed(MunicipioSeeder::class);

        [$codigo, $salida] = validarMapas();

        expect($codigo)->toBe(0, $salida)
            ->and($salida)->toContain('meta.json')->toContain('meta/san-martin.json');
    });

    it('los mapas de San Martín traen 45 barrios y 28 veredas con los alias de RF-MAP-03', function () {
        $barrios = collect(app(Mapas::class)->zonas('Meta', 'San Martín', 'barrios'));
        $veredas = collect(app(Mapas::class)->zonas('Meta', 'San Martín', 'veredas'));
        $alias = $barrios->pluck('alias', 'nombre');

        expect($barrios)->toHaveCount(45)
            ->and($veredas)->toHaveCount(28)
            ->and($alias['IV Centenario'])->toBe(['Cuarto Centenario', '4 Centenario'])
            ->and($alias['Once de Noviembre'])->toBe(['11 de Noviembre'])
            ->and($barrios->where('nombre', 'Los Molinos'))->toHaveCount(1);
    });

    it('pasa con un archivo de municipio válido', function () {
        $ruta = guardarMapa(carpetaGeo().'/meta/san-martin.json', mapaMunicipio());

        [$codigo, $salida] = validarMapas(['archivo' => $ruta]);

        expect($codigo)->toBe(0, $salida);
    });

    it('sin argumento revisa todos los archivos de la carpeta de mapas', function () {
        $carpeta = carpetaGeo();
        guardarMapa("{$carpeta}/meta/san-martin.json", mapaMunicipio());
        $malo = mapaMunicipio();
        $malo['municipio'] = 'Granada';
        $malo['veredas']['zonas'][0]['trazado'] = 'M0,0 40,0 40,50';
        guardarMapa("{$carpeta}/meta/granada.json", $malo);
        app()->instance(Mapas::class, new Mapas($carpeta));

        [$codigo, $salida] = validarMapas();

        expect($codigo)->toBe(1, $salida)
            ->and($salida)->toContain('meta/san-martin.json')->toContain('Veredas › La Castañeda: el trazado tiene un contorno sin cerrar con Z.');
    });

    it('falla con cada defecto del formato', function (Closure $romper, string $problema) {
        $datos = mapaMunicipio();
        $romper($datos);
        $ruta = guardarMapa(carpetaGeo().'/meta/san-martin.json', $datos);

        [$codigo, $salida] = validarMapas(['archivo' => $ruta]);

        expect($codigo)->toBe(1, $salida)
            ->and($salida)->toContain($problema);
    })->with([
        'formato desconocido' => [function (array &$d) {
            $d['formato'] = 2;
        }, 'El formato 2 no es una versión conocida (se espera 1).'],
        'nombre repetido sin distinguir prefijos ni artículos' => [function (array &$d) {
            $d['barrios']['zonas'][1]['nombre'] = 'Barrio El Prado';
        }, 'Barrios › Barrio El Prado: el nombre se repite con "El Prado".'],
        'alias igual al nombre de otra zona' => [function (array &$d) {
            $d['barrios']['zonas'][1]['alias'] = ['Prado'];
        }, 'Barrios › IV Centenario: el alias "Prado" se repite con "El Prado".'],
        'trazado con curvas' => [function (array &$d) {
            $d['barrios']['zonas'][0]['trazado'] = 'M0,0 C10,10 20,20 30,30Z';
        }, 'Barrios › El Prado: el trazado usa el comando "C"; solo se admiten M, L, H, V y Z.'],
        'trazado con comandos relativos' => [function (array &$d) {
            $d['barrios']['zonas'][0]['trazado'] = 'm0,0 l10,0 l0,10z';
        }, 'Barrios › El Prado: el trazado usa el comando "m"; solo se admiten M, L, H, V y Z.'],
        'trazado abierto' => [function (array &$d) {
            $d['barrios']['zonas'][0]['trazado'] = 'M0,0H100V100H0';
        }, 'Barrios › El Prado: el trazado tiene un contorno sin cerrar con Z.'],
        'coordenadas fuera del lienzo' => [function (array &$d) {
            $d['barrios']['zonas'][0]['trazado'] = 'M0,0H100V101H0Z';
        }, 'Barrios › El Prado: el trazado tiene coordenadas fuera del lienzo (200 × 100).'],
        'más de un decimal' => [function (array &$d) {
            $d['barrios']['zonas'][0]['trazado'] = 'M0,0H100.25V100H0Z';
        }, 'Barrios › El Prado: el trazado tiene coordenadas con más de un decimal.'],
        'rótulo fuera de su zona' => [function (array &$d) {
            $d['barrios']['zonas'][0]['rotulo'] = [150, 50];
        }, 'Barrios › El Prado: el rótulo no cae dentro de la zona.'],
        'rótulo en el hueco entre dos partes' => [function (array &$d) {
            $d['veredas']['zonas'][1]['rotulo'] = [80, 27];
        }, 'Veredas › Llano Grande: el rótulo no cae dentro de la zona.'],
        'municipio que no existe' => [function (array &$d) {
            $d['municipio'] = 'Villa Inventada';
        }, 'El municipio "Meta/Villa Inventada" no existe en la tabla de municipios.'],
        'nombre de archivo distinto del municipio' => [function (array &$d) {
            $d['municipio'] = 'Granada';
        }, 'El archivo debe llamarse meta/granada.json.'],
        'veredas sin borde' => [function (array &$d) {
            unset($d['veredas']['borde']);
        }, 'Veredas: falta "borde".'],
        'nivel sin fuente' => [function (array &$d) {
            $d['barrios']['fuente'] = '';
        }, 'Barrios: falta "fuente".'],
        'sin veredas ni barrios' => [function (array &$d) {
            unset($d['veredas'], $d['barrios']);
        }, 'El archivo del municipio debe traer "veredas", "barrios" o ambos.'],
        'nombre de vereda demasiado largo' => [function (array &$d) {
            $d['veredas']['zonas'][0]['nombre'] = str_repeat('a', 94);
        }, 'Veredas › '.str_repeat('a', 94).': el nombre pasa de 93 caracteres.'],
        'fondo que no existe' => [function (array &$d) {
            $d['barrios']['fondo'] = 'no-esta.jpg';
        }, 'Barrios: el fondo "no-esta.jpg" no existe junto al archivo.'],
        'fondo fuera de la carpeta' => [function (array &$d) {
            $d['barrios']['fondo'] = '../meta.jpg';
        }, 'Barrios: el fondo "../meta.jpg" debe ser un archivo JPG, PNG o WebP junto al JSON.'],
    ]);

    it('falla con un fondo de medidas distintas al lienzo', function () {
        $carpeta = carpetaGeo();
        planoDeFondo("{$carpeta}/meta/plano.png", 300, 100);
        $datos = mapaMunicipio();
        $datos['barrios']['fondo'] = 'plano.png';
        $ruta = guardarMapa("{$carpeta}/meta/san-martin.json", $datos);

        [$codigo, $salida] = validarMapas(['archivo' => $ruta]);

        expect($codigo)->toBe(1, $salida)
            ->and($salida)->toContain('Barrios: el fondo mide 300 × 100 y el lienzo 200 × 100.');
    });

    it('acepta un fondo con las medidas del lienzo', function () {
        $carpeta = carpetaGeo();
        planoDeFondo("{$carpeta}/meta/plano.png", 200, 100);
        $datos = mapaMunicipio();
        $datos['barrios']['fondo'] = 'plano.png';
        $ruta = guardarMapa("{$carpeta}/meta/san-martin.json", $datos);

        [$codigo, $salida] = validarMapas(['archivo' => $ruta]);

        expect($codigo)->toBe(0, $salida);
    });

    it('falla con un JSON dañado', function () {
        $ruta = carpetaGeo().'/meta/san-martin.json';
        File::put($ruta, '{"formato": 1,');

        [$codigo, $salida] = validarMapas(['archivo' => $ruta]);

        expect($codigo)->toBe(1, $salida)
            ->and($salida)->toContain('El archivo no es un JSON válido.');
    });

    it('en el archivo de departamento, una zona sin municipio es un error y un municipio sin zona, un aviso', function () {
        $ruta = guardarMapa(carpetaGeo().'/meta.json', [
            'formato' => 1,
            'departamento' => 'Meta',
            'fuente' => 'DANE — Marco Geoestadístico Nacional (MGN)',
            'lienzo' => [100, 100],
            'zonas' => [
                ['nombre' => 'San Martín', 'trazado' => 'M0,0H50V100H0Z', 'rotulo' => [25, 50]],
                ['nombre' => 'Ciudad Perdida', 'trazado' => 'M50,0H100V100H50Z', 'rotulo' => [75, 50]],
            ],
        ]);

        [$codigo, $salida] = validarMapas(['archivo' => $ruta]);

        expect($codigo)->toBe(1, $salida)
            ->and($salida)->toContain('Municipios › Ciudad Perdida: no es un municipio de Meta.')->toContain('Meta tiene municipios sin zona: Granada.');
    });

    it('un archivo de departamento completo pasa', function () {
        $ruta = guardarMapa(carpetaGeo().'/meta.json', [
            'formato' => 1,
            'departamento' => 'Meta',
            'fuente' => 'DANE',
            'lienzo' => [100, 100],
            'zonas' => [
                ['nombre' => 'San Martín', 'trazado' => 'M0,0H50V100H0Z', 'rotulo' => [25, 50]],
                ['nombre' => 'Granada', 'trazado' => 'M50,0H100V100H50Z', 'rotulo' => [75, 50]],
            ],
        ]);

        [$codigo, $salida] = validarMapas(['archivo' => $ruta]);

        expect($codigo)->toBe(0, $salida);
    });

    it('un archivo que no existe es un error', function () {
        [$codigo, $salida] = validarMapas(['archivo' => '/no/existe.json']);

        expect($codigo)->toBe(1, $salida)
            ->and($salida)->toContain('No se encontró el archivo');
    });

    it('la aplicación no usa un archivo de otra versión del formato', function () {
        $carpeta = carpetaGeo();
        $datos = mapaMunicipio();
        $datos['formato'] = 2;
        guardarMapa("{$carpeta}/meta/san-martin.json", $datos);
        $mapas = new Mapas($carpeta);

        expect($mapas->municipio('Meta', 'San Martín'))->toBeNull()
            ->and($mapas->niveles('Meta', 'San Martín'))->toBe([]);
    });
});
