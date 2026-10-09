<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\CambioClaveController;
use App\Http\Controllers\Auth\SesionController;
use Illuminate\Support\Facades\Route;

// Sin el grupo web: los monitores no abren sesión ni reciben cookies. Las cabeceras de seguridad son globales.
Route::get('/salud', fn () => response('ok', 200, ['Content-Type' => 'text/plain; charset=utf-8']))
    ->withoutMiddleware('web')
    ->name('salud');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->middleware('throttle:login-ip')->name('login.store');
});

Route::middleware(['auth', 'usuario.activo', 'limite.sesion'])->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    Route::get('/cambiar-clave', [CambioClaveController::class, 'edit'])->name('clave.edit');
    Route::put('/cuenta/clave', [CambioClaveController::class, 'update'])->name('clave.update');

    Route::middleware('clave.cambiada')->group(function () {
        // F3 reemplaza por InicioController (primera vista del menú).
        Route::inertia('/', 'dashboard')->name('inicio');
    });
});
