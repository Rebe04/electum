<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia as Assert;

it('muestra la página de ingreso', function () {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/login'));
});

it('envía a ingresar si no hay sesión', function () {
    $this->get('/')->assertRedirect('/login');
});

it('responde ok en /salud', function () {
    $this->get('/salud')->assertOk()->assertSee('ok', false);
});

it('ya no expone las rutas del starter kit que no aplican', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with(['/register', '/forgot-password', '/reset-password/x', '/settings/profile', '/settings/security', '/dashboard', '/two-factor-challenge']);

it('pide no indexar (RF-SIS-03)', function () {
    expect(file_get_contents(public_path('robots.txt')))->toContain('Disallow: /');

    $this->get('/login')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('valida en español (lang/es)', function () {
    expect(app()->getLocale())->toBe('es')
        ->and(__('validation.required', ['attribute' => 'teléfono']))->toBe('El campo teléfono es obligatorio.');
});
