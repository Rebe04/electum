<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Support\MonitoreoErrores;
use App\Support\ProxiesConfiables;

use function Pest\Laravel\call;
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
        ->and($r->headers->get('Permissions-Policy'))->toBe('camera=(), microphone=(), geolocation=(), payment=()')
        ->and($r->headers->get('Cross-Origin-Opener-Policy'))->toBe('same-origin')
        ->and($r->headers->get('Cross-Origin-Resource-Policy'))->toBe('same-origin')
        ->and($r->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and($r->headers->has('Strict-Transport-Security'))->toBeFalse();
})->with(['/login', '/up', '/no-existe']);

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
    $nonce = $m[1] ?? '';
    $html = (string) $r->getContent();
    expect($nonce)->not->toBe('');

    preg_match_all('/<(?:script|style|link)\b[^>]*>/i', $html, $etiquetas);
    $revisadas = 0;
    foreach ($etiquetas[0] as $etiqueta) {
        $esDatos = str_contains($etiqueta, 'type="application/json"');
        $esLink = str_starts_with(strtolower($etiqueta), '<link');
        if ($esDatos || ($esLink && ! preg_match('/rel="(stylesheet|modulepreload|preload)"/', $etiqueta))) {
            continue;
        }
        $revisadas++;
        expect($etiqueta)->toContain('nonce="'.$nonce.'"');
    }
    expect($revisadas)->toBeGreaterThan(3);
});

it('la página servida no trae modo oscuro ni fuentes externas (doc 06 §1)', function () {
    $html = (string) get(route('login'))->getContent();

    expect($html)->not->toContain('prefers-color-scheme')
        ->and($html)->not->toContain('fonts.bunny.net')
        ->and($html)->not->toContain('appearance');
});

it('las respuestas de error de middleware global también llevan las cabeceras', function () {
    $r = call('POST', '/login', [], [], [], ['CONTENT_LENGTH' => '999999999999']);

    expect($r->status())->toBe(413)
        ->and($r->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($r->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($r->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
});

it('las páginas de error HTML usan el nonce de la CSP', function () {
    $r = get('/no-existe');
    preg_match("/script-src 'self' 'nonce-([^']+)'/", (string) $r->headers->get('Content-Security-Policy'), $m);

    $nonce = $m[1] ?? '';
    preg_match_all('/<(?:script|style)\b[^>]*>/i', (string) $r->getContent(), $etiquetas);
    $ejecutables = array_filter($etiquetas[0], fn (string $etiqueta): bool => ! str_contains($etiqueta, 'type="application/json"'));

    expect($nonce)->not->toBe('')
        ->and($ejecutables)->not->toBeEmpty();
    foreach ($ejecutables as $etiqueta) {
        expect($etiqueta)->toContain('nonce="'.$nonce.'"');
    }
});

it('no falla si el nonce de la CSP está desactivado', function () {
    app()->forgetInstance('csp-nonce');
    app()->offsetUnset('csp-nonce');

    get('/up')->assertOk();
});

it('envía HSTS en producción', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(get('/up')->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains');
});

it('toma la IP real solo detrás del proxy local', function () {
    withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->withHeader('X-Forwarded-For', '203.0.113.9')
        ->post('/login', ['usuario' => 'nadie', 'password' => 'x']);
    withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeader('X-Forwarded-For', '203.0.113.9')
        ->post('/login', ['usuario' => 'nadie', 'password' => 'x']);

    expect(Auditoria::query()->orderBy('id')->pluck('ip')->all())->toBe(['203.0.113.9', '198.51.100.7']);
});

describe('RNF-04 Avisos (sonner) y Drawer (vaul) sin estilos en línea', function () {
    // Fragmento del CSS que sonner trae dentro de su JS para insertarlo con un <style> sin nonce.
    $fragmento = '--toast-icon-margin-start';

    it('sonner trae su CSS dentro del JS (lo que la compilación debe quitar)', function () use ($fragmento) {
        $fuente = (string) file_get_contents(base_path('node_modules/sonner/dist/index.mjs'));

        expect(preg_match_all('/__insertCSS\("(?:[^"\\\\]++|\\\\.)*+"\)/', $fuente, $llamadas))->toBe(1)
            ->and($llamadas[0][0])->toContain($fragmento);
    });

    it('el JS compilado no inserta el CSS de sonner y el CSS compilado sí lo incluye', function () use ($fragmento) {
        /** @var array<string, array{file: string, css?: list<string>}> $manifiesto */
        $manifiesto = json_decode((string) file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $archivos = collect($manifiesto)
            ->flatMap(fn (array $entrada): array => [$entrada['file'], ...($entrada['css'] ?? [])])
            ->unique();
        $contenido = fn (string $extension): string => $archivos
            ->filter(fn (string $archivo): bool => str_ends_with($archivo, $extension))
            ->map(fn (string $archivo): string => (string) file_get_contents(public_path('build/'.$archivo)))
            ->implode("\n");

        expect($contenido('.js'))->not->toContain($fragmento)
            ->and($contenido('.js'))->toContain('data-sonner-toaster')
            ->and($contenido('.css'))->toContain($fragmento);
    });

    it('el JS compilado no inserta el CSS de vaul y el CSS compilado sí lo incluye', function () {
        // Fragmento del CSS que vaul trae dentro de su JS (también está en vaul/style.css).
        $fragmento = 'touch-action:none;will-change:transform';

        /** @var array<string, array{file: string, css?: list<string>}> $manifiesto */
        $manifiesto = json_decode((string) file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $archivos = collect($manifiesto)
            ->flatMap(fn (array $entrada): array => [$entrada['file'], ...($entrada['css'] ?? [])])
            ->unique();
        $contenido = fn (string $extension): string => $archivos
            ->filter(fn (string $archivo): bool => str_ends_with($archivo, $extension))
            ->map(fn (string $archivo): string => (string) file_get_contents(public_path('build/'.$archivo)))
            ->implode("\n");

        expect($contenido('.js'))->not->toContain($fragmento)
            ->and($contenido('.js'))->toContain('data-vaul-drawer')
            ->and($contenido('.css'))->toContain('data-vaul-drawer');
    });
});

// RNF-11: el navegador solo puede enviar errores al servidor de Sentry del DSN configurado.
it('la CSP admite el servidor de Sentry solo si hay DSN del navegador', function (?string $dsn, string $connect) {
    config(['campana.sentry_navegador' => $dsn]);

    expect((string) get('/login')->headers->get('Content-Security-Policy'))->toContain($connect.';');
})->with([
    'sin DSN' => [null, "connect-src 'self'"],
    'DSN de Sentry' => ['https://abc123@o4507.ingest.us.sentry.io/4508', "connect-src 'self' https://o4507.ingest.us.sentry.io"],
    'DSN que no es https' => ['http://abc@o1.ingest.sentry.io/1', "connect-src 'self'"],
    'texto que no es DSN' => ['no-es-un-dsn', "connect-src 'self'"],
]);

it('Sentry del servidor no permite datos personales ni medición de rendimiento', function () {
    expect(config('sentry.send_default_pii'))->toBeFalse()
        ->and(config('sentry.traces_sample_rate'))->toBeNull()
        ->and(config('sentry.profiles_sample_rate'))->toBeNull()
        ->and(config('sentry.enable_logs'))->toBeFalse()
        ->and(config('sentry.breadcrumbs.sql_bindings'))->toBeFalse()
        ->and(config('sentry.breadcrumbs.cache'))->toBeFalse()
        ->and(config('sentry.before_send'))->toBe([MonitoreoErrores::class, 'evento'])
        ->and(config('sentry.before_breadcrumb'))->toBe([MonitoreoErrores::class, 'miga']);
});

// RNF-12: detrás de Cloudflare, la IP real solo se toma si la conexión viene de sus rangos.
it('detrás de Cloudflare toma la IP real solo desde sus rangos', function (bool $cloudflare, string $conexion, string $ip) {
    config(['campana.detras_de_cloudflare' => $cloudflare]);
    ProxiesConfiables::aplicar();

    withServerVariables(['REMOTE_ADDR' => $conexion])->withHeader('X-Forwarded-For', '190.85.10.20')
        ->post('/login', ['usuario' => 'nadie', 'password' => 'x']);

    expect(Auditoria::query()->value('ip'))->toBe($ip);
})->with([
    'Cloudflare IPv4' => [true, '172.64.10.1', '190.85.10.20'],
    'Cloudflare IPv6' => [true, '2606:4700::6810:84e5', '190.85.10.20'],
    'Nginx local' => [true, '127.0.0.1', '190.85.10.20'],
    'otra dirección' => [true, '8.8.8.8', '8.8.8.8'],
    'sin Cloudflare, aunque venga de sus rangos' => [false, '172.64.10.1', '172.64.10.1'],
]);

it('desde Cloudflare no se acepta otro dominio en X-Forwarded-Host', function () {
    config(['campana.detras_de_cloudflare' => true]);
    ProxiesConfiables::aplicar();

    $r = withServerVariables(['REMOTE_ADDR' => '172.64.10.1'])
        ->withHeaders(['X-Forwarded-Host' => 'atacante.co', 'X-Forwarded-Proto' => 'https'])
        ->get('/');

    $destino = (string) $r->headers->get('Location');
    expect($destino)->toStartWith('https://localhost');
    expect($destino)->not->toContain('atacante.co');
});
