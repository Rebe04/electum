<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

it('muestra la página de ingreso', function () {
    get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/login'));
});

it('envía a ingresar si no hay sesión', function () {
    get('/')->assertRedirect('/login');
});

it('responde ok en /salud', function () {
    get('/salud')->assertOk()->assertSee('ok', false);
});

it('/salud no abre sesión: los monitores no llenan la tabla sessions', function () {
    config(['session.driver' => 'database']);

    $r = get('/salud');

    $r->assertOk();
    expect($r->getContent())->toBe('ok')
        ->and($r->headers->getCookies())->toBe([])
        ->and(DB::table('sessions')->count())->toBe(0);
});

it('ya no expone las rutas del starter kit que no aplican', function (string $uri) {
    get($uri)->assertNotFound();
})->with(['/register', '/forgot-password', '/reset-password/x', '/settings/profile', '/settings/security', '/dashboard', '/two-factor-challenge']);

it('pide no indexar (RF-SIS-03)', function () {
    expect(file_get_contents(public_path('robots.txt')))->toContain('Disallow: /');

    get('/login')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('valida en español (lang/es)', function () {
    expect(app()->getLocale())->toBe('es')
        ->and(__('validation.required', ['attribute' => 'teléfono']))->toBe('El campo teléfono es obligatorio.');
});
