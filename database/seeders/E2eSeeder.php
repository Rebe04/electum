<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Rol;
use App\Models\Candidato;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Support\MunicipioPredeterminado;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Solo para las pruebas E2E (tests/e2e, Playwright): un testigo listo para reportar (T-900, clave
 * E2e12345), su puesto de 3 mesas y dos candidatos. Corre sobre una base recién migrada.
 */
class E2eSeeder extends Seeder
{
    public const string USUARIO = 'T-900';

    public const string CLAVE = 'E2e12345';

    public function run(): void
    {
        $puesto = Puesto::query()->create([
            'nombre' => 'Colegio E2E',
            'municipio_id' => MunicipioPredeterminado::id(),
            'mesas' => 3,
        ]);
        $coordinador = Usuario::query()->create([
            'codigo' => 'C-900', 'usuario' => 'C-900', 'nombre' => 'Coordinación E2E', 'rol' => Rol::Coordinador,
            'password' => Hash::make(self::CLAVE), 'activo' => true, 'cambiar_clave' => false,
        ]);
        $testigo = Usuario::query()->create([
            'codigo' => self::USUARIO, 'usuario' => self::USUARIO, 'nombre' => 'Testigo E2E', 'rol' => Rol::Testigo,
            'password' => Hash::make(self::CLAVE), 'activo' => true, 'cambiar_clave' => false,
        ]);
        Testigo::query()->create([
            'nombre_completo' => 'Testigo E2E', 'cedula' => '900900900', 'telefono' => '3000000900',
            'puesto_id' => $puesto->id, 'mesas' => [1, 2, 3],
            'responsabilidad_id' => Responsabilidad::query()->orderBy('id')->value('id'),
            'registrado_por' => $coordinador->id, 'activo' => true, 'usuario_id' => $testigo->id,
        ]);
        Candidato::query()->create(['nombre' => 'Lista A', 'orden' => 1]);
        Candidato::query()->create(['nombre' => 'Lista B', 'orden' => 2]);
    }
}
