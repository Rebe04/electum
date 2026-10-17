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
Schedule::command('backup:run')->cron(Programacion::cron((int) config('campana.respaldo_cada_horas')))
    ->timezone(Programacion::ZONA)->withoutOverlapping()->name('respaldo');
Schedule::command('backup:clean')->dailyAt('03:30')->timezone(Programacion::ZONA)->name('limpiar-respaldos');
Schedule::command('backup:monitor')->dailyAt('04:00')->timezone(Programacion::ZONA)->name('revisar-respaldos');
