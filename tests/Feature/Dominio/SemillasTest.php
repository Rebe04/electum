<?php

declare(strict_types=1);

use App\Exceptions\ConfiguracionInvalida;
use App\Models\Lista;
use App\Models\Municipio;
use App\Models\Referido;
use App\Support\MunicipioPredeterminado;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ResponsabilidadSeeder;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\seed;

it('siembra los 1.105 municipios de 33 departamentos, sin repetir', function () {
    seed(DatabaseSeeder::class);
    seed(DatabaseSeeder::class);

    expect(Municipio::query()->count())->toBe(1105)
        ->and(Municipio::query()->distinct()->count('departamento'))->toBe(33)
        ->and(Municipio::query()->where('nombre', 'Bogotá D.C.')->exists())->toBeTrue()
        ->and(Municipio::query()->where('nombre', 'Barrancominas')->exists())->toBeTrue()
        ->and(Municipio::query()->where('nombre', 'Belén de Bajirá')->exists())->toBeTrue();
});

it('precarga las 4 responsabilidades de testigos (RF-LIS-05, T-007)', function () {
    seed(DatabaseSeeder::class);
    seed(ResponsabilidadSeeder::class);

    expect(Lista::query()->responsabilidades()->orderBy('id')->pluck('nombre')->all())->toBe([
        'Testigo de mesa',
        'Testigo de puesto (coordinador de puesto)',
        'Testigo ante comisión escrutadora',
        'Testigo suplente',
    ]);
});

it('resuelve el municipio predeterminado (RN-13, T-006)', function (string $valor) {
    seed(DatabaseSeeder::class);
    config(['campana.municipio_predeterminado' => $valor]);

    expect(MunicipioPredeterminado::municipio()->etiqueta)->toBe('San Martín (Meta)');
})->with(['Meta/San Martín', ' Meta / San Martín ']);

it('no opera con un municipio predeterminado inexistente', function (string $valor) {
    seed(DatabaseSeeder::class);
    config(['campana.municipio_predeterminado' => $valor]);

    expect(fn () => MunicipioPredeterminado::id())->toThrow(
        ConfiguracionInvalida::class,
        "MUNICIPIO_PREDETERMINADO \"{$valor}\" no existe. Use el formato \"Departamento/Municipio\", por ejemplo \"Meta/San Martín\".",
    );
})->with(['Meta/Springfield', 'San Martín', 'meta/san martín']);

it('falla el comando campana:verificar si el municipio no existe', function () {
    seed(DatabaseSeeder::class);
    config(['session.driver' => 'database']); // phpunit.xml usa "array"

    expect(Artisan::call('campana:verificar'))->toBe(0)
        ->and(Artisan::output())->toContain('Municipio predeterminado: San Martín (Meta)');

    config(['campana.municipio_predeterminado' => 'Meta/Springfield']);

    expect(Artisan::call('campana:verificar'))->toBe(1)
        ->and(Artisan::output())->toContain('MUNICIPIO_PREDETERMINADO "Meta/Springfield" no existe.');
});

it('falla el comando campana:verificar si las sesiones no usan la base de datos', function () {
    seed(DatabaseSeeder::class);

    config(['session.driver' => 'database']);
    expect(Artisan::call('campana:verificar'))->toBe(0);

    config(['session.driver' => 'file']);
    expect(Artisan::call('campana:verificar'))->toBe(1)
        ->and(Artisan::output())->toContain('SESSION_DRIVER debe ser "database": cerrar las sesiones de un usuario depende de la tabla sessions.');
});

it('carga los datos de prueba de desarrollo con duplicados', function () {
    seed(DemoSeeder::class);

    expect(Referido::query()->count())->toBe(62)
        ->and(Referido::query()->activos()->duplicados()->count())->toBeGreaterThanOrEqual(2);
});
