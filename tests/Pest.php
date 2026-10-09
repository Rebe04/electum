<?php

declare(strict_types=1);

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as FoundationTestCase;
use Tests\TestCase;

use function Pest\Laravel\actingAs;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** Sesión autenticada como la deja un ingreso real (incluye el inicio para el límite de 3 días). */
function ingresarComo(Usuario $usuario): FoundationTestCase
{
    return actingAs($usuario)->withSession(['login_en' => now()->getTimestamp()]);
}
