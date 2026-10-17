<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;

/**
 * Cierre de F9: revisar y guardar 5.000 filas con 100.000 registros en la base, en pocos segundos.
 * Excluida de la corrida normal: `php artisan test --group=rendimiento`.
 */
it('revisa y guarda 5.000 filas con 100.000 registros en la base', function () {
    $lideres = Usuario::factory()->count(500)->lider()->create();
    $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id]);
    Barrio::factory()->create(['nombre' => 'Centro']);
    cienMilReferidos($lideres, $puesto, Barrio::factory()->create());
    $lider = $lideres->first();

    // La mitad son cédulas nuevas y la otra mitad ya existen con otros líderes.
    $filas = array_map(fn (int $n) => implode(';', [
        "Persona Número {$n}", (string) ($n % 2 === 0 ? 5000000 + $n : 1000000 + $n), '300'.str_pad((string) $n, 7, '0', STR_PAD_LEFT),
        '', 'San Martín', 'Colegio Central', (string) ($n % 30 + 1), 'Centro',
    ]), range(1, 5000));
    $csv = archivoTemporal("Nombre completo;Cédula;Teléfono;Departamento;Municipio;Puesto de votación;Mesa;Barrio o vereda\n".implode("\n", $filas));
    $archivo = fn () => new UploadedFile($csv, 'grande.csv', null, null, true);

    $inicio = hrtime(true);
    $revision = flashInertia(ingresarComo($lider)->from(route('referidos.index'))->post(route('importacion.store'), ['archivo' => $archivo()]), 'importacion');
    $revisar = (hrtime(true) - $inicio) / 1e9;

    $antes = Referido::query()->count();
    $inicio = hrtime(true);
    ingresarComo($lider)->from(route('referidos.index'))->post(route('importacion.store'), [
        'archivo' => $archivo(), 'guardar' => true, 'duplicados' => 'marcar', 'autorizacion_datos' => true,
    ])->assertSessionHasNoErrors();
    $guardar = (hrtime(true) - $inicio) / 1e9;

    fwrite(STDERR, sprintf(PHP_EOL.'  revisar 5.000 filas: %.2f s · guardar: %.2f s'.PHP_EOL, $revisar, $guardar));

    expect($revision)->toMatchArray(['total' => 5000, 'total_errores' => 0])
        ->and(Referido::query()->count() - $antes)->toBe(5000)
        ->and($revisar)->toBeLessThan(5)
        ->and($guardar)->toBeLessThan(8);
})->group('rendimiento');
