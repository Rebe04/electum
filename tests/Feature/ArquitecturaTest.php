<?php

declare(strict_types=1);

use App\Enums\EstadoEvento;
use App\Enums\EstadoReferido;
use App\Enums\PersonaAlmacen;
use App\Enums\PrioridadEvento;
use App\Enums\Rol;
use App\Enums\TipoEvento;
use App\Enums\TipoMovimiento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

arch('código estricto', function () {
    expect('App')->toUseStrictTypes();
});

arch('sin funciones de depuración', function () {
    expect(['dd', 'dump', 'ray', 'var_dump'])->not->toBeUsed();
});

arch('controladores delgados', function () {
    expect('App\Http\Controllers')->not->toUse('Illuminate\Support\Facades\DB');
});

arch('acciones con handle', function () {
    expect('App\Actions')->toHaveMethod('handle');
});

/**
 * Archivos de texto del proyecto (rutas relativas a $raiz, por defecto la raíz del repositorio)
 * donde se busca que no se cite el sistema anterior. Solo extensiones de texto: los binarios
 * (p. ej. database/database.sqlite) no se leen. Se excluyen por ruta exacta este archivo
 * (contiene el patrón) y el código generado.
 *
 * @return array<int, string>
 */
function archivosRevisados(?string $raiz = null): array
{
    $raiz ??= base_path();
    $extensiones = ['php', 'ts', 'tsx', 'js', 'css', 'json', 'md', 'yml', 'yaml'];
    $excluidos = ['tests/Feature/ArquitecturaTest.php'];
    $generados = ['resources/js/routes/', 'resources/js/actions/', 'resources/js/wayfinder/'];

    return collect(['app', 'bootstrap', 'build', 'config', 'database', 'routes', 'resources/js', 'tests'])
        ->filter(fn (string $directorio) => is_dir("{$raiz}/{$directorio}"))
        ->flatMap(fn (string $directorio) => File::allFiles("{$raiz}/{$directorio}"))
        ->map(fn (SplFileInfo $archivo) => str_replace("{$raiz}/", '', $archivo->getPathname()))
        ->filter(fn (string $ruta) => in_array(pathinfo($ruta, PATHINFO_EXTENSION), $extensiones, true))
        ->reject(fn (string $ruta) => in_array($ruta, $excluidos, true) || Str::startsWith($ruta, $generados))
        ->sort()
        ->values()
        ->all();
}

it('no cita el sistema anterior en el código', function () {
    $patron = '/legacy\/|\blegado\b|\b[a-z-]+\.js:\d+|scripts\/prueba/i';
    // La migración (RF-SIS-09, doc 10) es el único módulo que nombra al sistema anterior: el comando
    // `legado:importar` y sus textos. Ni allí se citan sus archivos ni su código.
    $migracion = ['app/Actions/Migracion/', 'app/Console/Commands/LegadoImportar.php', 'app/Exceptions/LegadoInvalido.php',
        'app/Support/Migracion/', 'tests/Feature/Migracion/', 'tests/Support/BaseLegado.php'];
    $sinNombre = '/legacy\/|\b[a-z-]+\.js:\d+|scripts\/prueba/i';

    $hallazgos = array_values(array_filter(
        archivosRevisados(),
        fn (string $ruta) => preg_match(Str::startsWith($ruta, $migracion) ? $sinNombre : $patron, (string) file_get_contents(base_path($ruta))) === 1,
    ));

    expect($hallazgos)->toBe([]);
});

it('revisa solo archivos de texto y excluye por ruta exacta, no por nombre', function () {
    $raiz = sys_get_temp_dir().'/arquitectura-'.Str::random(8);

    try {
        foreach ([
            'app/Modelo.php', 'app/logo.png', 'build/plugin.ts',
            'tests/Feature/ArquitecturaTest.php', 'tests/Support/ArquitecturaTest.php',
            'resources/js/app.tsx', 'resources/js/routes/generado.ts',
        ] as $ruta) {
            File::ensureDirectoryExists(dirname("{$raiz}/{$ruta}"));
            File::put("{$raiz}/{$ruta}", 'x');
        }

        expect(archivosRevisados($raiz))->toBe([
            'app/Modelo.php',
            'build/plugin.ts',
            'resources/js/app.tsx',
            'tests/Support/ArquitecturaTest.php',
        ]);
    } finally {
        File::deleteDirectory($raiz);
    }
});

it('el proyecto real incluye su propio código en la revisión', function () {
    $archivos = archivosRevisados();

    expect($archivos)->toContain('app/Support/MenuPrincipal.php', 'resources/js/app.tsx', 'build/sin-estilo-en-linea.ts')
        ->and($archivos)->not->toContain('tests/Feature/ArquitecturaTest.php')
        ->and($archivos)->not->toContain('database/database.sqlite');
});

it('las migraciones no dependen de clases de la app', function () {
    // Una migración es la foto del esquema en su fecha: si leyera un enum o un modelo, cambiar ese
    // código rompería las instalaciones nuevas. Los valores van escritos y se cambian con otra migración.
    $hallazgos = collect(File::files(database_path('migrations')))
        ->filter(fn (SplFileInfo $archivo) => preg_match('/\bApp\\\\/', (string) file_get_contents($archivo->getPathname())) === 1)
        ->map(fn (SplFileInfo $archivo) => $archivo->getFilename())
        ->values()
        ->all();

    expect($hallazgos)->toBe([]);
});

it('los valores permitidos en la base coinciden con los enums', function (string $restriccion, array $valores) {
    // La migración escribe los valores; esta prueba avisa si el enum cambia sin su migración.
    $definicion = (string) DB::table('pg_constraint')->where('conname', $restriccion)
        ->selectRaw('pg_get_constraintdef(oid) AS def')->value('def');
    preg_match_all("/'([^']+)'::/", $definicion, $coincidencias);

    expect($coincidencias[1])->toEqualCanonicalizing($valores);
})->with([
    'roles' => ['usuarios_rol_check', array_column(Rol::cases(), 'value')],
    'estado de los registros' => ['referidos_estado_check', array_column(EstadoReferido::cases(), 'value')],
    'tipo de movimiento del almacén' => ['movimientos_almacen_tipo_check', array_column(TipoMovimiento::cases(), 'value')],
    'persona del almacén' => ['movimientos_almacen_persona_tipo_check', array_column(PersonaAlmacen::cases(), 'value')],
    'tipo de evento' => ['agenda_eventos_tipo_check', array_column(TipoEvento::cases(), 'value')],
    'estado de evento' => ['agenda_eventos_estado_check', array_column(EstadoEvento::cases(), 'value')],
    'prioridad de evento' => ['agenda_eventos_prioridad_check', array_column(PrioridadEvento::cases(), 'value')],
]);
