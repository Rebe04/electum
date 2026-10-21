<?php

declare(strict_types=1);

use App\Console\Commands\CampanaVerificar;
use App\Enums\EstadoReferido;
use App\Enums\Rol;
use App\Enums\TipoMovimiento;
use App\Exceptions\ConfiguracionInvalida;
use App\Models\AgendaEvento;
use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\MovimientoLinea;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Responsabilidad;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Support\MunicipioPredeterminado;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ResponsabilidadSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Tester\CommandTester;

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

    expect(Responsabilidad::query()->orderBy('id')->pluck('nombre')->all())->toBe([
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

    expect(Artisan::call('campana:verificar'))->toBe(0)
        ->and(Artisan::output())->toContain('Municipio predeterminado: San Martín (Meta)', 'Colación española: es-x-icu');

    config(['campana.municipio_predeterminado' => 'Meta/Springfield']);

    expect(Artisan::call('campana:verificar'))->toBe(1)
        ->and(Artisan::output())->toContain('MUNICIPIO_PREDETERMINADO "Meta/Springfield" no existe.');
});

it('falla el comando campana:verificar si la base no pasa a minúsculas la Ñ y las tildes', function () {
    seed(DatabaseSeeder::class);

    expect(Artisan::call('campana:verificar'))->toBe(0)
        ->and(Artisan::output())->toContain('Minúsculas con Ñ y tildes: correctas');

    // Una base con la colación C: lower() solo cambia la A-Z.
    $comando = new class extends CampanaVerificar
    {
        protected function minusculasConTildes(): bool
        {
            return false;
        }
    };
    $comando->setLaravel(app());
    $probador = new CommandTester($comando);

    expect($probador->execute([]))->toBe(1)
        ->and($probador->getDisplay())->toContain('La base de datos no pasa a minúsculas la Ñ ni las tildes');
});

describe('DemoSeeder · datos de prueba de desarrollo', function () {
    it('carga listas, usuarios y registros con duplicados, descartes y sin mesa', function () {
        seed(DemoSeeder::class);

        expect(Puesto::query()->count())->toBeGreaterThanOrEqual(6)
            ->and(Barrio::query()->count())->toBeGreaterThanOrEqual(8)
            ->and(Usuario::query()->where('rol', Rol::Coordinador)->count())->toBe(3)
            ->and(Usuario::query()->where('rol', Rol::Lider)->count())->toBe(7)
            ->and(Referido::query()->count())->toBeGreaterThan(150)
            ->and(Referido::query()->activos()->duplicados()->count())->toBeGreaterThanOrEqual(8)
            ->and(Referido::query()->where('estado', EstadoReferido::Descartado)->count())->toBeGreaterThanOrEqual(5)
            ->and(Referido::query()->activos()->whereNull('mesa')->count())->toBeGreaterThan(0)
            ->and(Referido::query()->whereColumn('registrado_por', '<>', 'lider_id')->count())->toBeGreaterThan(0)
            ->and(Testigo::query()->count())->toBeGreaterThan(0)
            ->and(Candidato::query()->count())->toBe(3)
            ->and(Usuario::query()->where('rol', Rol::Almacenista)->count())->toBe(1)
            ->and(Insumo::query()->count())->toBe(5)
            ->and(MovimientoAlmacen::query()->where('tipo', TipoMovimiento::Entrega)->count())->toBeGreaterThan(5)
            ->and(MovimientoAlmacen::query()->whereNotNull('anulado_en')->count())->toBe(1)
            ->and(Usuario::query()->where('rol', Rol::CoordinadorAgenda)->count())->toBe(1)
            ->and(AgendaEvento::query()->count())->toBe(7);

        // Las existencias quedan como entradas + devoluciones − entregas vigentes (RF-ALM-02).
        $volantes = Insumo::query()->where('nombre', 'Volantes')->firstOrFail();
        $neto = MovimientoLinea::query()->where('insumo_id', $volantes->id)
            ->whereHas('movimiento', fn ($q) => $q->whereNull('anulado_en'))->with('movimiento')->get()
            ->sum(fn (MovimientoLinea $l): int => $l->movimiento->tipo->signo() * $l->cantidad);
        expect($volantes->existencia)->toBe($neto);

        // Las cuentas de prueba entran sin cambiar la clave.
        $lider = Usuario::query()->where('usuario', 'L-001')->firstOrFail();

        expect($lider->cambiar_clave)->toBeFalse()
            ->and(Hash::check(DemoSeeder::CLAVE, $lider->password))->toBeTrue();
    });

    it('se suma a una instalación con usuarios y no repite datos si se corre otra vez', function () {
        seed(DatabaseSeeder::class);
        $admin = Usuario::factory()->admin()->create(['usuario' => 'admin', 'codigo' => 'A-001']);
        $clave = $admin->password;

        seed(DemoSeeder::class);
        $conteos = [Puesto::query()->count(), Barrio::query()->count(), Usuario::query()->count(), Referido::query()->count()];
        seed(DemoSeeder::class);

        expect([Puesto::query()->count(), Barrio::query()->count(), Usuario::query()->count(), Referido::query()->count()])->toBe($conteos)
            ->and(Usuario::query()->where('rol', Rol::Admin)->count())->toBe(1)
            ->and($admin->fresh()->password)->toBe($clave)
            ->and(Referido::query()->count())->toBeGreaterThan(150);
    });

    it('no corre en producción', function () {
        app()->instance('env', 'production');

        expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class, 'DemoSeeder no se ejecuta en producción.');
        expect(Usuario::query()->count())->toBe(0);
    });
});
