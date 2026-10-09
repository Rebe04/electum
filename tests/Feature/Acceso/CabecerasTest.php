<?php

declare(strict_types=1);

use App\Models\Auditoria;

use function Pest\Laravel\get;
use function Pest\Laravel\withServerVariables;

beforeEach(function () {
    // La CSP se omite con `npm run dev` corriendo (APP_DEBUG + public/hot); en la prueba se fuerza.
    config(['csp.enabled_while_hot_reloading' => true]);
});

it('envía las cabeceras de seguridad en todas las respuestas', function (string $uri) {
    $r = get($uri);

    expect($r->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($r->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($r->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($r->headers->get('Permissions-Policy'))->toBe('microphone=(), geolocation=(), payment=()')
        ->and($r->headers->get('Cross-Origin-Opener-Policy'))->toBe('same-origin')
        ->and($r->headers->get('Cross-Origin-Resource-Policy'))->toBe('same-origin')
        ->and($r->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and($r->headers->has('Strict-Transport-Security'))->toBeFalse();
})->with(['/login', '/salud', '/no-existe']);

it('aplica una CSP sin unsafe-inline con el mismo nonce que el HTML', function () {
    $r = get('/login');
    $csp = (string) $r->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("base-uri 'none'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("img-src 'self' data: blob:");
    expect($csp)->not->toContain('unsafe-inline');

    preg_match("/script-src 'self' 'nonce-([^']+)'/", $csp, $m);
    expect($m[1] ?? null)->not->toBeNull()
        ->and((string) $r->getContent())->toContain('nonce="'.($m[1] ?? '').'"');
});

it('envía HSTS en producción', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(get('/salud')->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains');
});

it('toma la IP real solo detrás del proxy local', function () {
    withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withHeader('X-Forwarded-For', '203.0.113.9')
        ->postJson('/login', ['usuario' => 'nadie', 'clave' => 'x']);
    withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeader('X-Forwarded-For', '203.0.113.9')
        ->postJson('/login', ['usuario' => 'nadie', 'clave' => 'x']);

    expect(Auditoria::query()->orderBy('id')->pluck('ip')->all())->toBe(['203.0.113.9', '198.51.100.7']);
});
