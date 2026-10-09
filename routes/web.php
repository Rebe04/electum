<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\SesionController;
use Illuminate\Support\Facades\Route;

Route::get('/salud', fn () => response('ok', 200, ['Content-Type' => 'text/plain; charset=utf-8']))->name('salud');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->middleware('throttle:login-ip')->name('login.store');
});

Route::middleware(['auth', 'usuario.activo', 'limite.sesion'])->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    Route::inertia('/', 'dashboard')->name('inicio');
});
