<?php

declare(strict_types=1);

use App\Services\Sesiones;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// RF-AUT-02: limpieza periódica de sesiones vencidas (auth.js:139).
Schedule::call(fn () => Sesiones::limpiarVencidas())->hourly()->name('limpiar-sesiones');
