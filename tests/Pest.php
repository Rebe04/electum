<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Usuario;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as FoundationTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withSession;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** Sesión autenticada como la deja un ingreso real (incluye el inicio para el límite de 3 días). */
function ingresarComo(Usuario $usuario): FoundationTestCase
{
    return actingAs($usuario)->withSession(['login_en' => now()->getTimestamp()]);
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
function sesionGuardadaDe(Usuario $usuario, array $datos = []): FoundationTestCase
{
    Auth::forgetGuards();

    return withSession([
        guardWeb()->getName() => $usuario->getKey(),
        'login_en' => now()->getTimestamp(),
        ...$datos,
    ]);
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
