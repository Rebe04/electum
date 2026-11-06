<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Consultas\GuardarPreguntas;
use App\Enums\Rol;
use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\Insumo;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Support\MunicipioPredeterminado;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Solo para las pruebas E2E (tests/e2e, Playwright): un testigo listo para reportar (T-900, clave
 * E2e12345), su puesto de 3 mesas y dos candidatos; un encuestador (E-900) con una consulta abierta
 * y un barrio asignado; un líder (L-900) del coordinador C-900, con cédula 900111 para recibir insumos;
 * un administrador (A-900), un almacenista (ALM-900) con dos insumos en bodega y un coordinador de
 * agenda (AG-900) y un candidato de solo consulta (CAN-900). Corre sobre una
 * base recién migrada.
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
        Usuario::query()->create([
            'codigo' => 'L-900', 'usuario' => 'L-900', 'nombre' => 'Líder E2E', 'rol' => Rol::Lider, 'coordinador_id' => $coordinador->id, 'cedula' => '900111',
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

        $admin = Usuario::query()->create([
            'codigo' => 'A-900', 'usuario' => 'A-900', 'nombre' => 'Administración E2E', 'rol' => Rol::Admin,
            'password' => Hash::make(self::CLAVE), 'activo' => true, 'cambiar_clave' => false,
        ]);
        $encuestador = Usuario::query()->create([
            'codigo' => 'E-900', 'usuario' => 'E-900', 'nombre' => 'Encuestador E2E', 'rol' => Rol::Encuestador,
            'password' => Hash::make(self::CLAVE), 'activo' => true, 'cambiar_clave' => false,
        ]);
        $consulta = Consulta::query()->create(['nombre' => 'Sondeo E2E', 'creada_por' => $admin->id]);
        app(GuardarPreguntas::class)->handle($consulta, [
            ['id' => null, 'texto' => 'Si las elecciones fueran hoy, ¿por quién votaría?', 'opciones' => ['Lista A', 'Lista B', 'En blanco', 'No sabe / No responde'], 'principal' => true],
            ['id' => null, 'texto' => '¿Y su segunda opción?', 'opciones' => ['Lista A', 'Lista B', 'En blanco', 'Ninguna'], 'principal' => false],
            ['id' => null, 'texto' => '¿Qué tan decidido está?', 'opciones' => ['Totalmente decidido', 'Puede cambiar', 'No ha decidido'], 'principal' => false],
            ['id' => null, 'texto' => '¿Cuál es el problema más importante del municipio?', 'opciones' => ['Empleo', 'Vías'], 'principal' => false],
            ['id' => null, 'texto' => 'Rango de edad', 'opciones' => ['18–29', '30–44', '45–59', '60 o más'], 'principal' => false],
        ], 'Lista A');
        Usuario::query()->create([
            'codigo' => 'ALM-900', 'usuario' => 'ALM-900', 'nombre' => 'Almacén E2E', 'rol' => Rol::Almacenista,
            'password' => Hash::make(self::CLAVE), 'activo' => true, 'cambiar_clave' => false,
        ]);
        Usuario::query()->create([
            'codigo' => 'AG-900', 'usuario' => 'AG-900', 'nombre' => 'Agenda E2E', 'rol' => Rol::CoordinadorAgenda,
            'password' => Hash::make(self::CLAVE), 'activo' => true, 'cambiar_clave' => false, 'correo' => 'agenda@e2e.test',
        ]);
        Usuario::query()->create([
            'codigo' => 'CAN-900', 'usuario' => 'CAN-900', 'nombre' => 'Candidato E2E', 'rol' => Rol::Candidato,
            'password' => Hash::make(self::CLAVE), 'activo' => true, 'cambiar_clave' => false,
        ]);
        Insumo::query()->create(['nombre' => 'Afiches E2E', 'minimo_alerta' => 10])->forceFill(['existencia' => 100])->save();
        Insumo::query()->create(['nombre' => 'Gorras E2E', 'minimo_alerta' => 10])->forceFill(['existencia' => 5])->save();
        ConsultaAsignacion::query()->create([
            'consulta_id' => $consulta->id,
            'encuestador_id' => $encuestador->id,
            'barrio_id' => Barrio::query()->create(['nombre' => 'Barrio E2E', 'municipio_id' => MunicipioPredeterminado::id()])->id,
            'meta' => 30,
        ]);
    }
}
