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
 * Archivos de texto del proyecto (rutas relativas a la raíz) donde se busca que no se cite el
 * sistema anterior. Solo extensiones de texto: los binarios (p. ej. database/database.sqlite) no
 * se leen. Se excluyen por ruta exacta este archivo (contiene el patrón) y el código generado.
 *
 * @return array<int, string>
 */
function archivosRevisados(): array
{
    $extensiones = ['php', 'ts', 'tsx', 'js', 'css', 'json', 'md', 'yml', 'yaml'];
    $excluidos = ['tests/Feature/ArquitecturaTest.php'];
    $generados = ['resources/js/routes/', 'resources/js/actions/', 'resources/js/wayfinder/'];

    return collect(['app', 'bootstrap', 'build', 'config', 'database', 'routes', 'resources/js', 'tests'])
        ->flatMap(fn (string $directorio) => File::allFiles(base_path($directorio)))
        ->map(fn (SplFileInfo $archivo) => str_replace(base_path().'/', '', $archivo->getPathname()))
        ->filter(fn (string $ruta) => in_array(pathinfo($ruta, PATHINFO_EXTENSION), $extensiones, true))
        ->reject(fn (string $ruta) => in_array($ruta, $excluidos, true) || Str::startsWith($ruta, $generados))
        ->values()
        ->all();
}

it('no cita el sistema anterior en el código', function () {
    $patron = '/legacy\/|legado|\b[a-z-]+\.js:\d+|scripts\/prueba/i';

    $hallazgos = array_values(array_filter(
        archivosRevisados(),
        fn (string $ruta) => preg_match($patron, (string) file_get_contents(base_path($ruta))) === 1,
    ));

    expect($hallazgos)->toBe([]);
});

it('revisa solo archivos de texto y excluye por ruta exacta, no por nombre', function () {
    $binario = 'tests/Support/_prueba_binaria.png';
    $homonimo = 'tests/Support/ArquitecturaTest.php';

    try {
        File::put(base_path($binario), "\x89PNG legacy/");
        File::put(base_path($homonimo), "<?php\n");

        $archivos = archivosRevisados();

        expect($archivos)->not->toContain($binario)
            ->and($archivos)->toContain($homonimo)
            ->and($archivos)->not->toContain('tests/Feature/ArquitecturaTest.php')
            ->and($archivos)->toContain('app/Support/MenuPrincipal.php')
            ->and($archivos)->toContain('resources/js/app.tsx')
            ->and($archivos)->toContain('build/sin-estilo-en-linea.ts');
    } finally {
        File::delete([base_path($binario), base_path($homonimo)]);
    }
});
