<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// RF-AUT-02: limpieza periódica de sesiones vencidas (la lotería de config/session.php está desactivada).
Schedule::call(fn () => app('session')->driver()->getHandler()->gc((int) config('session.lifetime') * 60))
    ->hourly()->name('limpiar-sesiones');
