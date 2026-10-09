<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\CambioClaveController;
use App\Http\Controllers\Auth\SesionController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\InicioController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->middleware('throttle:login-ip')->name('login.store');
});

Route::middleware(['auth', 'limite.sesion'])->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    Route::get('/cambiar-clave', [CambioClaveController::class, 'edit'])->name('clave.edit');
    // RF-AUT-05: 6 intentos por minuto y usuario (adivinar la contraseña actual con la sesión abierta).
    Route::put('/cuenta/clave', [CambioClaveController::class, 'update'])->middleware('throttle:6,1')->name('clave.update');

    Route::middleware('clave.cambiada')->group(function () {
        Route::get('/', InicioController::class)->name('inicio');
        Route::get('/cuenta', [CuentaController::class, 'show'])->name('cuenta');
    });
});
