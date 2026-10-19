<?php

declare(strict_types=1);

use App\Support\Respaldos\ConservarUltimos;
use App\Support\Respaldos\Programacion;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event as Eventos;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Backup\Events\BackupZipWasCreated;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Backup\BackupJob;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;

use function Pest\Laravel\seed;

/**
 * Lee config/backup.php con las variables de entorno indicadas (se evalúa al cargarse).
 *
 * @param  array<string, string>  $variables
 * @return array<string, mixed>
 */
function configRespaldo(array $variables): array
{
    $anteriores = [];

    foreach ($variables as $nombre => $valor) {
        $anteriores[$nombre] = [$_ENV[$nombre] ?? null, $_SERVER[$nombre] ?? null, getenv($nombre)];
        $_ENV[$nombre] = $_SERVER[$nombre] = $valor;
        putenv("{$nombre}={$valor}");
    }

    try {
        return require config_path('backup.php');
    } finally {
        foreach ($anteriores as $nombre => [$env, $server, $put]) {
            if ($env === null) {
                unset($_ENV[$nombre]);
            } else {
                $_ENV[$nombre] = $env;
            }

            if ($server === null) {
                unset($_SERVER[$nombre]);
            } else {
                $_SERVER[$nombre] = $server;
            }

            putenv($put === false ? $nombre : "{$nombre}={$put}");
        }
    }
}

/** Crea `$cantidad` respaldos vacíos, uno por hora hacia atrás desde las 07:00. */
function respaldosFalsos(int $cantidad): void
{
    $carpeta = (string) config('backup.backup.name');

    foreach (range(0, $cantidad - 1) as $i) {
        $fecha = CarbonImmutable::parse('2026-10-17 07:00:00')->subHours($i);
        Storage::disk('respaldos')->put("{$carpeta}/{$fecha->format(BackupJob::FILENAME_FORMAT)}", 'zip');
    }
}

/** @return list<string> */
function respaldosGuardados(): array
{
    $archivos = array_map('basename', Storage::disk('respaldos')->allFiles((string) config('backup.backup.name')));
    sort($archivos);

    return $archivos;
}

/** Ruta local del único respaldo guardado en el disco falso. */
function unicoRespaldo(): string
{
    $archivos = Storage::disk('respaldos')->allFiles((string) config('backup.backup.name'));
    expect($archivos)->toHaveCount(1);

    return Storage::disk('respaldos')->path($archivos[0]);
}

describe('RF-SIS-05 · configuración del respaldo', function () {
    it('respalda la base de datos y los archivos privados en un disco propio fuera de ellos', function () {
        $config = configRespaldo(['AWS_BUCKET' => '', 'BACKUP_CORREO' => '']);

        expect($config['backup']['source']['files']['include'])->toBe([storage_path('app/private')])
            ->and($config['backup']['source']['databases'])->toBe(['pgsql'])
            ->and($config['backup']['destination']['disks'])->toBe(['respaldos'])
            ->and($config['monitor_backups'][0]['disks'])->toBe(['respaldos'])
            ->and($config['cleanup']['strategy'])->toBe(ConservarUltimos::class)
            ->and(config('filesystems.disks.respaldos.root'))->toBe(storage_path('app/respaldos'))
            ->and(config('filesystems.disks.respaldos.visibility'))->toBe('private')
            // Sin correo configurado no se envía ningún aviso.
            ->and(array_filter($config['notifications']['notifications']))->toBe([]);
    });

    it('copia también a Spaces cuando está configurado, sin hacerlo público (MEJORA-05)', function () {
        $config = configRespaldo(['AWS_BUCKET' => 'campana-respaldos']);

        expect($config['backup']['destination']['disks'])->toBe(['respaldos', 's3'])
            ->and($config['monitor_backups'][0]['disks'])->toBe(['respaldos', 's3'])
            ->and(config('filesystems.disks.s3.visibility'))->toBe('private');
    });

    it('avisa por correo solo de fallos y respaldos viejos cuando hay correo configurado', function () {
        $config = configRespaldo(['BACKUP_CORREO' => 'respaldos@campana.test']);

        expect(array_keys(array_filter($config['notifications']['notifications'])))->toBe([
            BackupHasFailedNotification::class,
            UnhealthyBackupWasFoundNotification::class,
            CleanupHasFailedNotification::class,
        ])->and($config['notifications']['mail']['to'])->toBe('respaldos@campana.test');
    });

    it('guarda los respaldos en una carpeta con el nombre de la campaña sin espacios', function () {
        $config = configRespaldo(['APP_NAME' => 'Campaña Pérez 2026']);

        expect($config['backup']['name'])->toBe('campana-perez-2026')
            ->and($config['monitor_backups'][0]['name'])->toBe('campana-perez-2026');
    });

    it('usa una carpeta propia aunque el nombre de la campaña no deje letras', function (string $nombre) {
        // Sin carpeta, los respaldos irían a la raíz del destino y la limpieza recorrería todo el Space.
        expect(configRespaldo(['APP_NAME' => $nombre])['backup']['name'])->toBe('electum');
    })->with(['vacío' => [''], 'solo signos' => ['¡¡¡ !!!']]);

    it('comprueba que el zip se abre y trae todos los archivos antes de guardarlo', function () {
        expect(configRespaldo([])['backup']['verify_backup'])->toBeTrue();
    });

    it('da por viejo un respaldo que pasa del período configurado más un día', function (string $horas, int $dias) {
        $config = configRespaldo(['RESPALDO_CADA_HORAS' => $horas]);

        expect($config['monitor_backups'][0]['health_checks'][MaximumAgeInDays::class])->toBe($dias);
    })->with([
        'diario' => ['24', 2],
        'cada 6 horas' => ['6', 2],
        'cada 2 días' => ['48', 3],
        // Igual que la programación: 30 horas se respaldan a diario.
        '30 horas = diario' => ['30', 2],
        'más de 28 días = cada 28 días' => ['1000', 29],
        'inválido = diario' => ['abc', 2],
    ]);
});

describe('RF-SIS-05 · programación', function () {
    it('calcula la expresión cron del respaldo según RESPALDO_CADA_HORAS', function (int $horas, string $cron) {
        expect(Programacion::cron($horas))->toBe($cron);
    })->with([
        'diario' => [24, '0 2 * * *'],
        'cada 6 horas' => [6, '0 */6 * * *'],
        'cada hora' => [1, '0 */1 * * *'],
        'cada 2 días' => [48, '0 2 */2 * *'],
        // Más de un día se redondea a días completos.
        '30 horas = diario' => [30, '0 2 * * *'],
        // El día del mes llega hasta 31: el salto se limita a 28 días.
        'más de 28 días = cada 28 días' => [1000, '0 2 */28 * *'],
    ]);

    it('libera el bloqueo de un respaldo interrumpido antes del siguiente', function (int $horas, int $minutos) {
        expect(Programacion::bloqueo($horas))->toBe($minutos);
    })->with([
        'cada 6 horas' => [6, 360],
        'diario' => [24, 1440],
        'cada 2 días' => [48, 1440],
    ]);

    it('programa el respaldo, la limpieza y la revisión en hora de Colombia', function () {
        $eventos = collect(app(Schedule::class)->events())
            ->filter(fn (Event $evento) => str_contains((string) $evento->command, 'backup:'))
            ->mapWithKeys(fn (Event $evento) => [trim(Str::afterLast((string) $evento->command, ' '), "'\"") => $evento]);

        expect($eventos->keys()->sort()->values()->all())->toBe(['backup:clean', 'backup:monitor', 'backup:run'])
            ->and($eventos['backup:run']->expression)->toBe('0 2 * * *')
            ->and($eventos['backup:run']->withoutOverlapping)->toBeTrue()
            ->and($eventos['backup:run']->expiresAt)->toBe(1440)
            ->and($eventos['backup:clean']->expression)->toBe('30 3 * * *')
            ->and($eventos['backup:monitor']->expression)->toBe('0 4 * * *')
            ->and($eventos->every(fn (Event $evento) => $evento->timezone === 'America/Bogota'))->toBeTrue();
    });
});

describe('RF-SIS-05 · limpieza', function () {
    it('en el disco del servidor conserva solo los RESPALDOS_CONSERVAR_LOCAL más recientes', function () {
        Storage::fake('respaldos');
        config(['campana.respaldos_conservar_local' => 3, 'campana.respaldos_conservar' => 30]);
        respaldosFalsos(5);

        Artisan::call('backup:clean', ['--disable-notifications' => true]);

        expect(respaldosGuardados())->toBe([
            '2026-10-17-05-00-00.zip',
            '2026-10-17-06-00-00.zip',
            '2026-10-17-07-00-00.zip',
        ]);
    });

    it('no borra nada mientras haya menos respaldos que los que se conservan (7 en el servidor por defecto)', function () {
        Storage::fake('respaldos');
        respaldosFalsos(4);

        Artisan::call('backup:clean', ['--disable-notifications' => true]);

        expect(respaldosGuardados())->toHaveCount(4);
    });

    it('falla (y avisa) si un destino no deja borrar un respaldo viejo', function () {
        // Como el disco s3: un borrado fallido devuelve false en vez de lanzar.
        Storage::fake('respaldos', ['throw' => false]);
        Eventos::fake([CleanupHasFailed::class]);
        config(['campana.respaldos_conservar_local' => 1]);
        respaldosFalsos(2);
        // Una carpeta de solo lectura hace las veces de una llave de Spaces sin permiso de borrado.
        $carpeta = Storage::disk('respaldos')->path((string) config('backup.backup.name'));
        chmod($carpeta, 0555);

        try {
            Artisan::call('backup:clean');
        } finally {
            chmod($carpeta, 0755);
        }

        expect(respaldosGuardados())->toHaveCount(2);
        Eventos::assertDispatched(CleanupHasFailed::class, fn (CleanupHasFailed $evento) => str_contains(
            $evento->exception->getMessage(), '2026-10-17-06-00-00.zip',
        ));
    });
});

describe('RF-SIS-05 · respaldo manual', function () {
    // pg_dump viene con PostgreSQL en el servidor: sin él no hay respaldos, así que estas pruebas fallan.
    beforeEach(fn () => Storage::fake('respaldos'));

    it('genera un zip con la base de datos sin el contenido de sesiones ni caché', function () {
        expect(Artisan::call('backup:run', ['--only-db' => true, '--disable-notifications' => true]))->toBe(0);

        $zip = new ZipArchive;
        $zip->open(unicoRespaldo());
        $volcado = (string) $zip->getFromName('db-dumps/postgresql-'.config('database.connections.pgsql.database').'.sql');
        $zip->close();

        expect($volcado)->toContain('CREATE TABLE public.usuarios', 'CREATE TABLE public.sessions', 'COPY public.usuarios')
            ->and($volcado)->not->toContain('COPY public.sessions')
            ->and($volcado)->not->toContain('COPY public.cache ');
    });

    it('deja los temporales del respaldo (volcado y zip) solo al alcance del dueño', function () {
        // Fuera de las pruebas (artisan, scheduler) Laravel ya emite CommandStarting por cada comando.
        app(ConsoleKernel::class)->rerouteSymfonyCommandEvents();
        $umask = umask(0022);
        $permisos = [];
        Eventos::listen(BackupZipWasCreated::class, function (BackupZipWasCreated $evento) use (&$permisos) {
            $permisos = [fileperms($evento->pathToZip) & 0777, fileperms(dirname($evento->pathToZip)) & 0777];
        });

        try {
            Artisan::call('backup:run', ['--only-db' => true, '--disable-notifications' => true]);
        } finally {
            umask($umask);
        }

        expect($permisos)->toBe([0600, 0700]);
    });

    it('cifra el zip cuando hay contraseña de respaldo', function () {
        config(['backup.backup.password' => 'clave-de-prueba']);

        Artisan::call('backup:run', ['--only-db' => true, '--disable-notifications' => true]);

        $zip = new ZipArchive;
        $zip->open(unicoRespaldo());
        $metodo = $zip->statIndex(0)['encryption_method'] ?? ZipArchive::EM_NONE;
        $zip->close();

        expect($metodo)->not->toBe(ZipArchive::EM_NONE);
    });
});

describe('RF-SIS-05 · verificación de la instalación', function () {
    beforeEach(fn () => seed(DatabaseSeeder::class));

    it('falla si los respaldos salen a Spaces sin contraseña de cifrado', function () {
        config(['backup.backup.destination.disks' => ['respaldos', 's3'], 'backup.backup.password' => null]);

        expect(Artisan::call('campana:verificar'))->toBe(1)
            ->and(Artisan::output())->toContain('BACKUP_ARCHIVE_PASSWORD');
    });

    it('advierte en producción si los respaldos locales no se cifran', function () {
        app()->detectEnvironment(fn () => 'production');
        config(['backup.backup.password' => '']);

        expect(Artisan::call('campana:verificar'))->toBe(0)
            ->and(Artisan::output())->toContain('BACKUP_ARCHIVE_PASSWORD');
    });

    it('confirma el cifrado cuando hay contraseña', function () {
        config(['backup.backup.destination.disks' => ['respaldos', 's3'], 'backup.backup.password' => 'clave']);

        expect(Artisan::call('campana:verificar'))->toBe(0)
            ->and(Artisan::output())->toContain('Respaldos cifrados en: respaldos, s3');
    });
});
