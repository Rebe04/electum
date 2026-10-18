<?php

declare(strict_types=1);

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
