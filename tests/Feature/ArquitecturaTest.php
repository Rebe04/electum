<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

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

it('no cita el sistema anterior en el código', function () {
    $patron = '/legacy\/|legado|\b[a-z-]+\.js:\d+|scripts\/prueba/i';
    $generados = ['resources/js/routes', 'resources/js/actions', 'resources/js/wayfinder'];

    $hallazgos = collect(['app', 'bootstrap', 'config', 'database', 'routes', 'resources/js', 'tests'])
        ->flatMap(fn (string $directorio) => File::allFiles(base_path($directorio)))
        ->reject(fn (SplFileInfo $archivo) => $archivo->getFilename() === 'ArquitecturaTest.php'
            || collect($generados)->contains(fn (string $dir) => str_contains($archivo->getPathname(), base_path($dir).'/')))
        ->filter(fn (SplFileInfo $archivo) => preg_match($patron, (string) file_get_contents($archivo->getPathname())) === 1)
        ->map(fn (SplFileInfo $archivo) => str_replace(base_path().'/', '', $archivo->getPathname()))
        ->values()
        ->all();

    expect($hallazgos)->toBe([]);
});
