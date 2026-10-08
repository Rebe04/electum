<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Rol;
use App\Enums\TipoLista;
use App\Models\Candidato;
use App\Models\Lista;
use App\Models\Referido;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Support\MunicipioPredeterminado;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Datos de prueba para desarrollo, basados en el escenario de doc 08 §2:
 * puestos, barrios, coordinadores, líderes, referidos (con duplicados), testigos y candidatos.
 *
 * Uso: php artisan db:seed --class=DemoSeeder   (todas las cuentas con la clave Demo12345)
 */
class DemoSeeder extends Seeder
{
    public const CLAVE = 'Demo12345';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder no se ejecuta en producción.');
        }

        $this->call(DatabaseSeeder::class);

        if (Usuario::query()->exists()) {
            $this->command->warn('Ya hay usuarios: no se cargan datos de prueba.');

            return;
        }

        $municipio = MunicipioPredeterminado::id();

        $puestos = collect(['I.E. Colegio Central' => 12, 'Escuela La Esperanza' => 8, 'Coliseo Municipal' => 15])
            ->map(fn (int $mesas, string $nombre) => Lista::query()->create([
                'tipo' => TipoLista::Puesto, 'nombre' => $nombre, 'municipio_id' => $municipio, 'mesas' => $mesas,
            ]))->values();

        $barrios = collect(['Centro', 'El Bosque', 'Vereda La Castañeda'])
            ->map(fn (string $nombre) => Lista::query()->create(['tipo' => TipoLista::Barrio, 'nombre' => $nombre]));

        $cuenta = fn (Rol $rol, string $codigo, string $nombre, ?Usuario $coordinador = null) => Usuario::query()->create([
            'codigo' => $codigo, 'usuario' => $rol === Rol::Admin ? 'admin' : $codigo, 'nombre' => $nombre, 'rol' => $rol,
            'password' => self::CLAVE, 'cambiar_clave' => false, 'coordinador_id' => $coordinador?->id,
            'telefono' => fake()->numerify('3#########'),
        ]);

        $admin = $cuenta(Rol::Admin, 'A-001', 'Administrador');
        $c1 = $cuenta(Rol::Coordinador, 'C-001', 'Coordinadora Uno');
        $c2 = $cuenta(Rol::Coordinador, 'C-002', 'Coordinador Dos');
        $lideres = collect([
            $cuenta(Rol::Lider, 'L-001', fake()->name(), $c1),
            $cuenta(Rol::Lider, 'L-002', fake()->name(), $c1),
            $cuenta(Rol::Lider, 'L-003', fake()->name(), $c2),
            $cuenta(Rol::Lider, 'L-004', fake()->name(), $c2),
            $cuenta(Rol::Lider, 'L-005', fake()->name()),
        ]);

        foreach ($lideres as $lider) {
            Referido::factory()->count(12)->de($lider)->state(fn () => [
                'municipio_id' => $municipio,
                'puesto_id' => $puestos->random()->id,
                'barrio_id' => $barrios->random()->id,
                'mesa' => fake()->boolean(85) ? (string) fake()->numberBetween(1, 8) : null,
            ])->create();
        }

        // La misma persona con dos líderes de coordinadores distintos (duplicado).
        Referido::factory()->de($lideres[0])->create([
            'nombre_completo' => 'María Fernanda López', 'cedula' => '1122334455', 'telefono' => '3105551234',
            'municipio_id' => $municipio, 'puesto_id' => $puestos[0]->id, 'barrio_id' => $barrios[0]->id,
        ]);
        Referido::factory()->de($lideres[2])->create([
            'nombre_completo' => 'María Fernanda López', 'cedula' => '1122334455', 'telefono' => '3105551234',
            'municipio_id' => $municipio, 'puesto_id' => $puestos[0]->id, 'barrio_id' => $barrios[0]->id,
        ]);

        $responsabilidad = Lista::query()->responsabilidades()->where('nombre', 'Testigo de mesa')->value('id');

        foreach ([[$c1, 0, '1, 2, 3'], [$c1, 1, '1-4'], [$c2, 2, '5, 6'], [$admin, 2, '7']] as [$registra, $puesto, $mesas]) {
            Testigo::factory()->registradoPor($registra)->conMesas($mesas)->create([
                'puesto_id' => $puestos[$puesto]->id, 'responsabilidad_id' => $responsabilidad,
            ]);
        }

        foreach (['Candidato Uno', 'Candidato Dos', 'Candidato Tres'] as $orden => $nombre) {
            Candidato::query()->create(['nombre' => $nombre, 'orden' => $orden + 1]);
        }

        $this->command->info('Datos de prueba cargados. Usuarios: admin, C-001, C-002, L-001…L-005. Clave: '.self::CLAVE);
    }
}
