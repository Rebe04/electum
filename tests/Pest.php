<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Auditoria;
use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\ReporteMesa;
use App\Models\ReporteVoto;
use App\Models\Responsabilidad;
use App\Models\Testigo;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Database\Factories\ConsultaFactory;
use Database\Seeders\MunicipioSeeder;
use Database\Seeders\ResponsabilidadSeeder;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as FoundationTestCase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Support\SessionKey;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\seed;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withSession;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** Sesión autenticada como la deja un ingreso real (incluye el inicio para el límite de 3 días). */
function ingresarComo(Usuario $usuario): TestCase
{
    return casoActual(actingAs($usuario)->withSession(['login_en' => now()->getTimestamp()]));
}

/**
 * Las funciones de Pest\Laravel declaran el TestCase del framework; las pruebas de Feature
 * extienden Tests\TestCase (arriba), así que se comprueba y se devuelve con ese tipo.
 */
function casoActual(FoundationTestCase $caso): TestCase
{
    if (! $caso instanceof TestCase) {
        throw new LogicException('La prueba debe extender Tests\\TestCase.');
    }

    return $caso;
}

/** Guard de sesión de la aplicación (`web`). */
function guardWeb(): SessionGuard
{
    return Auth::guard('web');
}

/**
 * Petición "en frío" de un dispositivo con la sesión de $usuario abierta: el guard se olvida y
 * vuelve a buscar la cuenta con el id guardado en la sesión, como en un proceso PHP nuevo.
 *
 * @param  array<string, mixed>  $datos  claves adicionales de la sesión (p. ej. `password_hash_web`)
 */
function sesionGuardadaDe(Usuario $usuario, array $datos = []): TestCase
{
    Auth::forgetGuards();

    return casoActual(withSession([
        guardWeb()->getName() => $usuario->getKey(),
        'login_en' => now()->getTimestamp(),
        ...$datos,
    ]));
}

/**
 * Cabeceras de una visita Inertia (la aplicación abierta en el navegador).
 *
 * @return array<string, string>
 */
function cabecerasInertia(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
    ];
}

/** En pruebas Laravel omite la verificación de origen/CSRF; aquí se activa la real. */
function activarCsrf(): void
{
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
}

/**
 * Sesión de $usuario guardada en la tabla `sessions`, con su última actividad hace $minutos.
 * Devuelve el id que el navegador enviaría en la cookie (`withCookie(config('session.cookie'), $id)`).
 */
function sesionEnBase(Usuario $usuario, int $minutos): string
{
    config(['session.driver' => 'database']);
    $id = Str::random(40);

    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $usuario->getKey(),
        'payload' => base64_encode(json_encode([
            '_token' => Str::random(40),
            'login_web_'.sha1(SessionGuard::class) => $usuario->getKey(),
            'login_en' => now()->getTimestamp(),
        ], JSON_THROW_ON_ERROR)),
        'last_activity' => now()->subMinutes($minutos)->getTimestamp(),
    ]);

    return $id;
}

/**
 * Detalles auditados con la acción $accion, en orden.
 *
 * @return list<string|null>
 */
function detallesDeAuditoria(string $accion): array
{
    return array_values(Auditoria::query()->where('accion', $accion)->orderBy('id')->get()
        ->map(fn (Auditoria $fila): ?string => $fila->detalle)->all());
}

/** Municipio predeterminado de la configuración de pruebas (RN-13). */
function sanMartin(): Municipio
{
    return Municipio::query()->firstOrCreate(['departamento' => 'Meta', 'nombre' => 'San Martín']);
}

function granada(): Municipio
{
    return Municipio::query()->firstOrCreate(['departamento' => 'Meta', 'nombre' => 'Granada']);
}

/** Contraseña temporal que imprime un comando de consola (RF-AUT-09, RF-AUT-10). */
function claveImpresa(string $salida): string
{
    preg_match('/Contraseña temporal: ([A-Za-z0-9]{5}-[A-Za-z0-9]{5})/', $salida, $m);

    return $m[1] ?? '';
}

/**
 * Dato flash de Inertia que dejó la respuesta (p. ej. `credenciales`).
 *
 * @param  TestResponse<Response>  $respuesta
 */
function flashInertia(TestResponse $respuesta, string $clave): mixed
{
    $respuesta->assertRedirect();
    $flash = app('session.store')->get(SessionKey::FLASH_DATA, []);

    return is_array($flash) ? ($flash[$clave] ?? null) : null;
}

/**
 * Carga de rendimiento (grupo `rendimiento`): 100.000 referidos repartidos entre $lideres; 1 de cada
 * 7 sin mesa y 1 de cada 50 descartado. Una de cada 20 filas repite la cédula de la anterior, que es
 * de otro líder: 5.000 repetidas, de las que 1.000 están descartadas, así que quedan 4.000 cruces.
 *
 * @param  Collection<int, Usuario>  $lideres
 */
function cienMilReferidos(Collection $lideres, Puesto $puesto, Barrio $barrio): void
{
    // Los 1.105 municipios, como en una instalación real: hay consultas que los recorren todos.
    seed(MunicipioSeeder::class);
    $ids = '{'.$lideres->pluck('id')->implode(',').'}';

    DB::statement(<<<'SQL'
        insert into referidos (nombre_completo, cedula, telefono, municipio_id, puesto_id, mesa, barrio_id, lider_id, registrado_por, autorizacion_datos, estado)
        select (array['Ana','Beto','Carla','Diego','Elena','Fabio','Gloria','Hugo','Inés','Jorge','Karen','Luis','María','Nelson','Olga','Pedro','Rosa','Sergio','Tania','Víctor'])[g % 20 + 1]
               || ' ' || (array['López','Ruiz','Díaz','Gómez','Pérez','Rojas','Vega','Gil','Castro','Muñoz','Ortiz','Silva','Reyes','Mora','Vargas','Herrera','Medina','Cruz','Ríos','Sáenz','Peña','Rincón','Parra','Suárez','Mejía','Acosta','Duarte','Niño','Ibáñez','Zapata'])[g / 20 % 30 + 1]
               || ' ' || (array['Arango','Bernal','Cuervo','Delgado','Escobar','Franco','Guerrero','Hoyos','Jaramillo','Londoño','Montoya','Naranjo','Osorio','Patiño','Quintero','Restrepo','Salazar','Toro','Uribe','Valencia','Zuluaga','Álvarez','Ospina','Cárdenas','Bedoya'])[g / 600 % 25 + 1], (1000000 + case when g % 20 = 0 then g - 1 else g end)::text, '300' || lpad(g::text, 7, '0'),
               ?, ?, case when g % 7 = 0 then null else (g % 30 + 1)::text end, ?,
               (?::bigint[])[g % ? + 1], (?::bigint[])[g % ? + 1], true, case when g % 50 = 0 then 'descartado' else 'activo' end
        from generate_series(1, 100000) as g
        SQL, [sanMartin()->id, $puesto->id, $barrio->id, $ids, $lideres->count(), $ids, $lideres->count()]);
    DB::statement('analyze referidos');
}

/**
 * C-001 con L-001 y L-002, C-002 con L-003, L-004 sin coordinador. La cédula 100 la tienen
 * activa L-001, L-002 y L-003 (y descartada L-004): es el único cruce.
 *
 * @return array<string, Usuario>
 */
function escenarioCruces(): array
{
    $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
    $c1 = Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Díaz']);
    $c2 = Usuario::factory()->coordinador()->create(['codigo' => 'C-002', 'nombre' => 'Ciro Vega']);
    $l1 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-001', 'nombre' => 'Ana Pérez']);
    $l2 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-002', 'nombre' => 'Beto Ruiz']);
    $l3 = Usuario::factory()->lider($c2)->create(['codigo' => 'L-003', 'nombre' => 'Lina Gil']);
    $l4 = Usuario::factory()->lider()->create(['codigo' => 'L-004', 'nombre' => 'Raúl Mora']);

    foreach ([$l1, $l2, $l3] as $i => $lider) {
        Referido::factory()->de($lider)->create(['cedula' => '100', 'nombre_completo' => 'María López', 'creado_en' => now()->subDays(3 - $i)]);
    }
    Referido::factory()->de($l4)->descartado()->create(['cedula' => '100']);

    // Sin cruce: la otra fila está descartada, o solo la tiene un líder.
    Referido::factory()->de($l1)->create(['cedula' => '200']);
    Referido::factory()->de($l2)->descartado()->create(['cedula' => '200']);
    Referido::factory()->de($l1)->create(['cedula' => '300']);

    return compact('admin', 'c1', 'c2', 'l1', 'l2', 'l3', 'l4');
}

/**
 * Escenario I de doc 08 §7 (RF-INF-02…04). Congela el reloj en el 17/10/2026 a las 15:00 de
 * Bogotá; "hoy 08:00" es de ese día. Devuelve los usuarios por código y los referidos r1…r7.
 *
 * @return array{usuarios: array<string, Usuario>, r: array<int, Referido>, sanMartin: Municipio, granada: Municipio, puesto: Puesto, centro: Barrio, esperanza: Barrio}
 */
function escenarioInformes(): array
{
    travelTo(CarbonImmutable::parse('2026-10-17 15:00', 'America/Bogota'));
    // En UTC: Eloquent guarda la hora tal como viene, sin convertir la zona.
    $hoy = fn (string $hora) => CarbonImmutable::parse("2026-10-17 {$hora}", 'America/Bogota')->utc();

    $sanMartin = sanMartin();
    $granada = granada();
    $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => $sanMartin->id]);
    $centro = Barrio::factory()->create(['nombre' => 'Centro']);
    $esperanza = Barrio::factory()->create(['nombre' => 'La Esperanza']);

    $u = ['A-001' => Usuario::factory()->admin()->create(['codigo' => 'A-001', 'nombre' => 'Administrador'])];
    $u['C-001'] = Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Gómez']);
    $u['C-002'] = Usuario::factory()->coordinador()->create(['codigo' => 'C-002', 'nombre' => 'Darío Mora']);
    $u['L-001'] = Usuario::factory()->lider($u['C-001'])->create(['codigo' => 'L-001', 'nombre' => 'Ana Pérez', 'ultimo_acceso' => now()->subHours(2)]);
    $u['L-002'] = Usuario::factory()->lider($u['C-001'])->create(['codigo' => 'L-002', 'nombre' => 'Beto Ruiz']);
    $u['L-003'] = Usuario::factory()->lider($u['C-002'])->create(['codigo' => 'L-003', 'nombre' => 'Ciro Díaz', 'ultimo_acceso' => now()->subHours(30)]);
    $u['L-004'] = Usuario::factory()->lider($u['C-001'])->inactivo()->create(['codigo' => 'L-004', 'nombre' => 'Eva Sáenz']);

    $registro = fn (string $lider, string $nombre, string $cedula, array $lugar, ?string $mesa, Barrio $barrio, CarbonImmutable $creado, string $estado = 'activo') => Referido::factory()->de($u[$lider])->create([
        'nombre_completo' => $nombre, 'cedula' => $cedula, ...$lugar, 'mesa' => $mesa, 'barrio_id' => $barrio->id,
        'creado_en' => $creado, 'estado' => $estado, 'motivo_descarte' => $estado === 'activo' ? null : 'Prueba',
    ]);
    $central = ['municipio_id' => $sanMartin->id, 'puesto_id' => $puesto->id, 'puesto_texto' => null];
    $rural = fn (string $texto) => ['municipio_id' => $granada->id, 'puesto_id' => null, 'puesto_texto' => $texto];

    $r = [
        1 => $registro('L-001', 'María López', '100', $central, '1', $centro, $hoy('08:00')),
        2 => $registro('L-001', 'José Ríos', '200', $central, null, $centro, $hoy('08:10')),
        3 => $registro('L-002', 'Maria Lopez', '100', $central, '10', $centro, $hoy('08:20')),
        4 => $registro('L-003', 'María López', '100', $rural('Escuela Rural'), '2', $esperanza, $hoy('08:30')),
        5 => $registro('L-003', 'Luis Gil', '300', $rural('escuela rural'), null, $esperanza, $hoy('08:40')),
        6 => $registro('C-001', 'Rosa Vega', '400', $central, '2', $esperanza, CarbonImmutable::now()->subDays(10)->utc()),
        7 => $registro('L-002', 'José Ríos', '200', $central, '3', $centro, $hoy('08:50'), 'descartado'),
    ];

    return ['usuarios' => $u, 'r' => $r, 'sanMartin' => $sanMartin, 'granada' => $granada, 'puesto' => $puesto, 'centro' => $centro, 'esperanza' => $esperanza];
}

/**
 * Hojas del archivo: nombre => filas (valores de cada celda, con su tipo PHP).
 *
 * @return array<string, list<array<int, mixed>>>
 */
function leerLibro(string $ruta): array
{
    $lector = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));
    $lector->open($ruta);
    $hojas = [];

    foreach ($lector->getSheetIterator() as $hoja) {
        $filas = [];
        foreach ($hoja->getRowIterator() as $fila) {
            // Sin las celdas vacías del final (el lector completa hasta el ancho de la hoja).
            $valores = $fila->toArray();
            while ($valores !== [] && end($valores) === '') {
                array_pop($valores);
            }
            $filas[] = array_values($valores);
        }
        $hojas[$hoja->getName()] = $filas;
    }

    $lector->close();

    return $hojas;
}

/** XML de una parte del archivo (p. ej. `xl/worksheets/sheet1.xml`). */
function parteDelLibro(string $ruta, string $parte): string
{
    $zip = new ZipArchive;
    $zip->open($ruta);
    $xml = (string) $zip->getFromName($parte);
    $zip->close();

    return $xml;
}

function archivoTemporal(string $contenido, string $extension = 'csv'): string
{
    $ruta = tempnam(sys_get_temp_dir(), 'lector').'.'.$extension;
    file_put_contents($ruta, $contenido);

    return $ruta;
}

/**
 * Libro .xlsx con una hoja por elemento de `$hojas` (nombre => filas de celdas OpenSpout o valores).
 *
 * @param  array<string, list<list<mixed>>>  $hojas
 */
function libroXlsx(array $hojas): string
{
    $ruta = tempnam(sys_get_temp_dir(), 'libro').'.xlsx';
    $escritor = new Writer;
    $escritor->openToFile($ruta);
    $primera = true;

    foreach ($hojas as $nombre => $filas) {
        $hoja = $primera ? $escritor->getCurrentSheet() : $escritor->addNewSheetAndMakeItCurrent();
        $primera = false;
        $hoja->setName($nombre);

        foreach ($filas as $valores) {
            $escritor->addRow(new Row(array_map(fn (mixed $v): Cell => $v instanceof Cell ? $v : Cell::fromValue($v), $valores)));
        }
    }

    $escritor->close();

    return $ruta;
}

/**
 * C-001 con L-001; C-002 con L-002; un puesto y un barrio en San Martín.
 *
 * @return array<string, mixed>
 */
function escenarioFichas(): array
{
    $puesto = Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id, 'mesas' => 12]);
    $barrio = Barrio::factory()->create(['nombre' => 'Centro']);
    $c1 = Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Gómez']);
    $c2 = Usuario::factory()->coordinador()->create(['codigo' => 'C-002', 'nombre' => 'Ciro Vega']);
    $l1 = Usuario::factory()->lider($c1)->create(['codigo' => 'L-001', 'nombre' => 'Ana Pérez']);
    $l2 = Usuario::factory()->lider($c2)->create(['codigo' => 'L-002', 'nombre' => 'Beto Ruiz']);

    return ['admin' => Usuario::factory()->admin()->create(), 'c1' => $c1, 'c2' => $c2, 'l1' => $l1, 'l2' => $l2, 'puesto' => $puesto, 'barrio' => $barrio];
}

/**
 * Admin, C-001 y C-002; un puesto de 6 mesas en San Martín; las responsabilidades precargadas.
 *
 * @return array<string, mixed>
 */
function escenarioTestigos(): array
{
    seed(ResponsabilidadSeeder::class);

    return [
        'admin' => Usuario::factory()->admin()->create(['codigo' => 'A-001']),
        'c1' => Usuario::factory()->coordinador()->create(['codigo' => 'C-001', 'nombre' => 'Carla Gómez']),
        'c2' => Usuario::factory()->coordinador()->create(['codigo' => 'C-002']),
        'puesto' => Puesto::factory()->create(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id, 'mesas' => 6]),
        'responsabilidad' => Responsabilidad::query()->where('nombre', 'Testigo de mesa')->firstOrFail(),
    ];
}

/**
 * Escenario C de doc 08 §7 (RF-TES-08).
 *
 * @return array<string, Usuario>
 */
function escenarioCobertura(): array
{
    $e = escenarioTestigos();
    $central = $e['puesto'];
    $norte = Puesto::factory()->create(['nombre' => 'Escuela Norte', 'municipio_id' => sanMartin()->id, 'mesas' => null]);
    $coliseo = Puesto::factory()->create(['nombre' => 'Coliseo', 'municipio_id' => sanMartin()->id, 'mesas' => 4, 'activo' => false]);

    foreach ([
        [$e['c1'], $central, [1, 2, 3], true],
        [$e['c2'], $central, [3, 4], true],
        [$e['c2'], $central, [5, 6], false],
        [$e['c2'], $central, null, true],
        [$e['c2'], $norte, [1, 2], true],
        [$e['c2'], $coliseo, [1], true],
    ] as [$registra, $puesto, $mesas, $activo]) {
        Testigo::factory()->registradoPor($registra)->create([
            'puesto_id' => $puesto->id, 'mesas' => $mesas, 'activo' => $activo, 'responsabilidad_id' => $e['responsabilidad']->id,
        ]);
    }

    return ['admin' => $e['admin'], 'c1' => $e['c1']];
}

/**
 * @param  array<string, mixed>  $e
 * @param  array<string, mixed>  $atributos
 */
function testigoDe(array $e, Usuario $registra, array $atributos = []): Testigo
{
    return Testigo::factory()->registradoPor($registra)->create([
        'puesto_id' => $e['puesto']->id, 'responsabilidad_id' => $e['responsabilidad']->id, ...$atributos,
    ]);
}

/**
 * Usuario testigo con su testigo activo enlazado (RF-DIA-01), en "Colegio Central" (San Martín,
 * 6 mesas) salvo que se pase otro puesto.
 *
 * @param  array<string, mixed>  $testigo  atributos del testigo (p. ej. `mesas`)
 */
function testigoQueReporta(array $testigo = [], ?Puesto $puesto = null): Usuario
{
    $puesto ??= Puesto::query()->firstOrCreate(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id], ['mesas' => 6]);
    $usuario = Usuario::factory()->testigo()->create();
    Testigo::factory()->create(['puesto_id' => $puesto->id, 'usuario_id' => $usuario->id, ...$testigo]);

    return $usuario;
}

/**
 * "Lista A" y "Lista B", activos y en ese orden del tarjetón.
 *
 * @return array{0: Candidato, 1: Candidato}
 */
function candidatosE14(): array
{
    return [
        Candidato::factory()->create(['nombre' => 'Lista A', 'orden' => 1]),
        Candidato::factory()->create(['nombre' => 'Lista B', 'orden' => 2]),
    ];
}

/**
 * Datos de un E-14 que cuadra (50 + 30 + 5 + 3 + 2 = 90 en la urna), con foto.
 *
 * @param  list<Candidato>  $candidatos
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function datosE14(array $candidatos, array $cambios = []): array
{
    return [
        'mesa' => 1,
        'cliente_id' => (string) Str::uuid(),
        'sufragantes' => 100,
        'votos_urna' => 90,
        'votos' => [$candidatos[0]->id => 50, $candidatos[1]->id => 30],
        'blanco' => 5,
        'nulos' => 3,
        'no_marcados' => 2,
        'observaciones' => null,
        'foto' => UploadedFile::fake()->image('e14.jpg', 800, 1000),
        ...$cambios,
    ];
}

/**
 * Escenario E de doc 08 §7 (RF-DIA-06, RF-DIA-07): "Lista A" y "Lista B"; Colegio Central (4
 * mesas) y Escuela Norte (sin mesas); testigos T1 (C-001, mesas 1 y 2), T2 (C-001, mesa 1) y T3
 * (C-002, mesa 3); reportes R1…R4 del 25 de octubre (hora de Colombia).
 *
 * @param  array<string, string>  $horas  hora local de cada reporte, para las variantes (p. ej. ['R1' => '09:00'])
 * @return array{admin: Usuario, c1: Usuario, c2: Usuario, a: Candidato, b: Candidato, central: Puesto, norte: Puesto, T1: Testigo, T2: Testigo, T3: Testigo, R1: ReporteMesa, R2: ReporteMesa, R3: ReporteMesa, R4: ReporteMesa}
 */
function escenarioDiaE(array $horas = []): array
{
    $e = escenarioTestigos();
    [$a, $b] = candidatosE14();
    $central = $e['puesto'];
    $central->update(['mesas' => 4]);
    $norte = Puesto::factory()->create(['nombre' => 'Escuela Norte', 'municipio_id' => sanMartin()->id, 'mesas' => null]);
    $testigos = [
        'T1' => testigoDe($e, $e['c1'], ['nombre_completo' => 'Testigo Uno', 'telefono' => '3000000001', 'mesas' => [1, 2]]),
        'T2' => testigoDe($e, $e['c1'], ['nombre_completo' => 'Testigo Dos', 'telefono' => '3000000002', 'mesas' => [1]]),
        'T3' => testigoDe($e, $e['c2'], ['nombre_completo' => 'Testigo Tres', 'telefono' => '3000000003', 'mesas' => [3]]),
    ];
    $reportar = function (string $nombre, Testigo $testigo, int $mesa, string $hora, array $cifras) use ($a, $b, $central, $horas): ReporteMesa {
        [$votosA, $votosB, $blanco, $nulos, $noMarcados, $urna] = $cifras;
        $reporte = ReporteMesa::factory()->create([
            'testigo_id' => $testigo->id, 'puesto_id' => $central->id, 'mesa' => $mesa,
            'sufragantes' => null, 'votos_urna' => $urna, 'blanco' => $blanco, 'nulos' => $nulos, 'no_marcados' => $noMarcados,
            // En UTC, como lo guarda la aplicación (Eloquent escribe la fecha sin su desfase).
            'creado_en' => CarbonImmutable::parse('2026-10-25 '.($horas[$nombre] ?? $hora), 'America/Bogota')->utc(),
        ]);
        ReporteVoto::query()->insert([
            ['reporte_id' => $reporte->id, 'candidato_id' => $a->id, 'votos' => $votosA],
            ['reporte_id' => $reporte->id, 'candidato_id' => $b->id, 'votos' => $votosB],
        ]);

        return $reporte;
    };

    // Lista A, Lista B, blanco, nulos, no marcados, urna.
    $reportes = [
        'R1' => $reportar('R1', $testigos['T1'], 1, '08:00', [50, 30, 5, 3, 2, 90]),
        'R2' => $reportar('R2', $testigos['T2'], 1, '09:00', [52, 30, 5, 1, 2, 90]),
        'R3' => $reportar('R3', $testigos['T1'], 2, '08:30', [40, 20, 3, 1, 1, 65]),
        'R4' => $reportar('R4', $testigos['T3'], 3, '10:00', [30, 25, 2, 2, 1, 60]),
    ];

    return [
        'admin' => $e['admin'], 'c1' => $e['c1'], 'c2' => $e['c2'], 'a' => $a, 'b' => $b, 'central' => $central, 'norte' => $norte,
        'T1' => $testigos['T1'], 'T2' => $testigos['T2'], 'T3' => $testigos['T3'],
        'R1' => $reportes['R1'], 'R2' => $reportes['R2'], 'R3' => $reportes['R3'], 'R4' => $reportes['R4'],
    ];
}

/**
 * Escenario Q de doc 08 §7 (RF-CON-06…10): "Sondeo Q" con Ana (de la campaña), Beto y Carla;
 * encuestadores E-001 Elena Ruiz y E-002 Mario Díaz; barrios Centro, Norte y Sur. Ahora: 20 de
 * octubre de 2026, 15:00 en Colombia.
 *
 * - Asignaciones: E-001 Centro 40 y Norte 20; E-002 Sur 30 y Centro 10 (meta total 100).
 * - 42 válidas: Centro 32 (30 de E-001 el 15 de octubre, cada 20 minutos desde las 08:00; 2 de
 *   E-002 el 18 a las 12:00 y el 19 a las 23:30), Norte 6 (E-001, hoy de 09:00 a 09:05, un
 *   minuto entre cada una: "6 o más en 10 minutos") y Sur 4 (E-002, hoy de 10:00 a 11:00, cada
 *   20 minutos, idénticas: "4 respuestas idénticas seguidas").
 * - 10 anuladas en Sur (E-002, hoy desde las 12:00, una por minuto; no cuentan ni dan alertas).
 * - El rango de edad recorre 18–29, 30–44, 45–59 y 60 o más en el orden de Centro y luego Norte,
 *   así ninguna respuesta de E-001 es idéntica a la anterior.
 *
 * @return array{admin: Usuario, consulta: Consulta, e1: Usuario, e2: Usuario, centro: Barrio, norte: Barrio, sur: Barrio, anuladas: list<int>}
 */
function escenarioQ(): array
{
    travelTo(CarbonImmutable::parse('2026-10-20 15:00', 'America/Bogota'));
    $admin = Usuario::factory()->admin()->create(['codigo' => 'A-900']);
    $consulta = Consulta::factory()->create(['nombre' => 'Sondeo Q', 'creada_por' => $admin->id]);
    ConsultaFactory::preguntasDe($consulta, [
        'Intención' => ['Ana', 'Beto', 'Carla'],
        'Segunda' => ['Ana', 'Beto', 'Carla', 'Ninguna'],
        'Decisión' => ['Totalmente decidido', 'Puede cambiar', 'No ha decidido'],
        'Problema' => ['Empleo', 'Vías', 'Salud'],
        'Edad' => ['18–29', '30–44', '45–59', '60 o más'],
    ], 'Intención', 'Ana');
    $e1 = Usuario::factory()->encuestador()->create(['codigo' => 'E-001', 'nombre' => 'Elena Ruiz']);
    $e2 = Usuario::factory()->encuestador()->create(['codigo' => 'E-002', 'nombre' => 'Mario Díaz']);
    [$centro, $norte, $sur] = array_map(fn (string $n): Barrio => Barrio::factory()->create(['nombre' => $n]), ['Centro', 'Norte', 'Sur']);

    foreach ([[$e1, $centro, 40], [$e1, $norte, 20], [$e2, $sur, 30], [$e2, $centro, 10]] as [$e, $b, $meta]) {
        ConsultaAsignacion::factory()->create(['consulta_id' => $consulta->id, 'encuestador_id' => $e->id, 'barrio_id' => $b->id, 'meta' => $meta]);
    }

    $bloques = fn (array $grupos): array => array_merge(...array_map(fn (array $g): array => array_fill(0, $g[4], array_slice($g, 0, 4)), $grupos));
    // Intención, segunda, decisión, problema y cuántas.
    $centroRespuestas = $bloques([
        ['Beto', 'Ana', 'Totalmente decidido', 'Empleo', 5],
        ['Beto', 'Ana', 'Totalmente decidido', 'Vías', 3],
        ['Beto', 'Ninguna', 'Puede cambiar', 'Empleo', 4],
        ['Beto', 'Ninguna', 'No ha decidido', 'Salud', 2],
        ['Ana', 'Beto', 'Totalmente decidido', 'Empleo', 6],
        ['Ana', 'Carla', 'Totalmente decidido', 'Vías', 3],
        ['Ana', 'Carla', 'Puede cambiar', 'Salud', 3],
        ['Carla', 'Ana', 'Totalmente decidido', 'Vías', 2],
        ['Carla', 'Ana', 'Puede cambiar', 'Empleo', 2],
        ['Carla', 'Ana', 'No ha decidido', 'Salud', 2],
    ]);
    $norteRespuestas = $bloques([
        ['Ana', 'Beto', 'Totalmente decidido', 'Empleo', 4],
        ['Beto', 'Ana', 'Puede cambiar', 'Vías', 2],
    ]);
    $edades = ['18–29', '30–44', '45–59', '60 o más'];
    $local = fn (string $hora): CarbonImmutable => CarbonImmutable::parse($hora, 'America/Bogota')->utc();
    $crear = fn (Usuario $e, Barrio $b, array $r, string $edad, CarbonImmutable $hora, array $extra = []): ConsultaRespuesta => ConsultaRespuesta::factory()->responde([
        'Intención' => $r[0], 'Segunda' => $r[1], 'Decisión' => $r[2], 'Problema' => $r[3], 'Edad' => $edad,
    ])->create([
        'consulta_id' => $consulta->id, 'encuestador_id' => $e->id, 'barrio_id' => $b->id,
        'capturada_en' => $hora, 'recibida_en' => $hora, ...$extra,
    ]);

    foreach ($centroRespuestas as $i => $r) {
        $hora = match (true) {
            $i < 30 => $local('2026-10-15 08:00')->addMinutes(20 * $i),
            $i === 30 => $local('2026-10-18 12:00'),
            default => $local('2026-10-19 23:30'),
        };
        $crear($i < 30 ? $e1 : $e2, $centro, $r, $edades[$i % 4], $hora);
    }

    foreach ($norteRespuestas as $i => $r) {
        $crear($e1, $norte, $r, $edades[(32 + $i) % 4], $local('2026-10-20 09:00')->addMinutes($i));
    }

    for ($i = 0; $i < 4; $i++) {
        $crear($e2, $sur, ['Ana', 'Beto', 'Puede cambiar', 'Vías'], '18–29', $local('2026-10-20 10:00')->addMinutes(20 * $i));
    }

    $anuladas = [];

    for ($i = 0; $i < 10; $i++) {
        $anuladas[] = $crear($e2, $sur, ['Carla', 'Ninguna', 'No ha decidido', 'Salud'], '60 o más', $local('2026-10-20 12:00')->addMinutes($i), [
            'anulada' => true, 'motivo_anulacion' => 'Inventadas', 'anulada_por' => $admin->id,
        ])->id;
    }

    return compact('admin', 'consulta', 'e1', 'e2', 'centro', 'norte', 'sur', 'anuladas');
}

/**
 * Una consulta con estas preguntas (`{texto: [opciones]}`); la primera es la principal si no se dice otra.
 *
 * @param  array<string, list<string>>  $preguntas
 * @param  array<string, mixed>  $atributos
 */
function consultaConPreguntas(array $preguntas, ?string $principal = null, ?string $campana = null, array $atributos = []): Consulta
{
    $consulta = Consulta::factory()->create($atributos);
    ConsultaFactory::preguntasDe($consulta, $preguntas, $principal, $campana);

    return $consulta;
}

/** Administrador de las pruebas de consultas (RF-CON): el mismo en toda la prueba. */
function adminConsultas(): Usuario
{
    return Usuario::query()->where('codigo', 'A-901')->first() ?? Usuario::factory()->admin()->create(['codigo' => 'A-901']);
}

/** Hashes del sistema anterior (`crypto.scrypt`, N = 16384, r = 8, p = 1, sal fija), RF-SIS-10. */
const HEREDADA_CLAVE = 'scrypt$AAECAwQFBgcICQoLDA0ODw==$4qvw1JhLou0tN1PNWnJHYEtCnfMn3klFD4XH9lt6pMHyqaOaH9NFKgMTq2blhZnXMiduH4jP6GmUUukXVUJYNg==';
const HEREDADA_UNICODE = 'scrypt$AAECAwQFBgcICQoLDA0ODw==$yrehCoByB2V4kuY7YI/lH85yh0prlrZj3r5YXinavBpAaIFoVKxO8MF9QOpsIMJ1zF7q5B0YuOr0vFpfZ0iVSg==';

/** Administrador para las pruebas del almacén (RF-ALM). */
function adminAlmacen(): Usuario
{
    return Usuario::query()->where('codigo', 'A-001')->first() ?? Usuario::factory()->admin()->create(['codigo' => 'A-001']);
}

/**
 * Editar un usuario desde Usuarios con sus datos actuales y estos cambios (RF-USU-05).
 *
 * @param  array<string, mixed>  $cambios
 * @return TestResponse<Response>
 */
function editarRolDe(Usuario $quien, Usuario $usuario, array $cambios): TestResponse
{
    return ingresarComo($quien)->from(route('usuarios.index'))->put(route('usuarios.update', $usuario), [
        'rol' => $usuario->rol->value, 'nombre' => $usuario->nombre, 'codigo' => $usuario->codigo,
        'telefono' => $usuario->telefono, 'coordinador_id' => $usuario->coordinador_id, 'activo' => $usuario->activo,
        ...$cambios,
    ]);
}

/**
 * Datos de la ficha de alguien nuevo del equipo, válidos (RF-USU-03): en San Martín, con
 * puesto y barrio de la lista y una cédula distinta en cada llamada.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function fichaNueva(array $cambios = []): array
{
    $puesto = Puesto::query()->where('nombre', 'I.E. Central')->first()
        ?? Puesto::factory()->create(['nombre' => 'I.E. Central', 'municipio_id' => sanMartin()->id]);
    $barrio = Barrio::query()->where('nombre', 'Centro')->first() ?? Barrio::factory()->create(['nombre' => 'Centro']);

    return [
        'telefono' => '3001234567',
        'cedula' => (string) fake()->unique()->numberBetween(1_000_000, 99_999_999),
        'municipio_id' => $puesto->municipio_id,
        'puesto_id' => $puesto->id,
        'mesa' => '4',
        'barrio_id' => $barrio->id,
        'autorizacion_datos' => true,
        ...$cambios,
    ];
}
