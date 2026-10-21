<?php

declare(strict_types=1);

use App\Support\Respaldos\Programacion;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// RF-AUT-02: limpieza periódica de sesiones vencidas (la lotería de config/session.php está desactivada).
Schedule::call(fn () => app('session')->driver()->getHandler()->gc((int) config('session.lifetime') * 60))
    ->hourly()->name('limpiar-sesiones');

// RF-SIS-05 · MEJORA-05: respaldo (base + fotos) cada RESPALDO_CADA_HORAS, limpieza que conserva los
// RESPALDOS_CONSERVAR más recientes y revisión diaria (aviso por correo si BACKUP_CORREO está definido).
$cadaHoras = (int) config('campana.respaldo_cada_horas');
$zona = (string) config('campana.zona_horaria');
Schedule::command('backup:run')->cron(Programacion::cron($cadaHoras))
    ->timezone($zona)->withoutOverlapping(Programacion::bloqueo($cadaHoras))->name('respaldo');
Schedule::command('backup:clean')->dailyAt('03:30')->timezone($zona)->name('limpiar-respaldos');
Schedule::command('backup:monitor')->dailyAt('04:00')->timezone($zona)->name('revisar-respaldos');

// RF-AGE-07: recordatorios de la agenda por correo, cada minuto.
Schedule::command('agenda:recordatorios')->everyMinute()->withoutOverlapping(5)->name('recordatorios-agenda');
