<?php

declare(strict_types=1);

use App\Models\Usuario;

use function Pest\Laravel\get;

describe('RF-SIS-04 Manifest de la PWA', function () {
    it('lleva el nombre de la campaña, pantalla completa, los colores y el icono de la marca, sin ingresar', function () {
        config(['app.name' => 'Campaña Ñandú']);

        get('/manifest.webmanifest')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertExactJson([
                'name' => 'Campaña Ñandú',
                'short_name' => 'Campaña Ñandú',
                'lang' => 'es-CO',
                'display' => 'standalone',
                'start_url' => '/',
                'scope' => '/',
                'background_color' => '#0A0F2C',
                'theme_color' => '#0A0F2C',
                'icons' => [
                    ['src' => '/icono.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
                    ['src' => '/icono-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/icono-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => '/icono-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
                ],
            ]);
    });

    it('no abre sesión ni manda cookies', function () {
        $respuesta = get('/manifest.webmanifest')->assertOk();

        expect($respuesta->headers->getCookies())->toBe([]);
    });

    it('las páginas enlazan el manifest y el icono del iPhone, y los iconos existen', function () {
        ingresarComo(Usuario::factory()->admin()->create())->get(route('cuenta'))
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/apple-touch-icon.png">', false);

        foreach (['icono-192.png', 'icono-512.png', 'icono-maskable-512.png', 'apple-touch-icon.png'] as $icono) {
            expect(file_exists(public_path($icono)))->toBeTrue();
        }
    });
});

describe('RF-SIS-08 Archivos que descarga el celular', function () {
    it('la compilación y el precache no incluyen las pruebas del cliente', function () {
        /** @var array<string, array{file: string}> $manifiesto */
        $manifiesto = json_decode((string) file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $prueba = '/\.test[.-]/';

        expect(preg_grep($prueba, array_keys($manifiesto)))->toBe([])
            ->and(preg_grep($prueba, array_column($manifiesto, 'file')))->toBe([])
            ->and((string) file_get_contents(public_path('sw.js')))->not->toMatch('/\.test-[\w-]+\.js/')
            ->and(array_keys($manifiesto))->toContain('resources/js/pages/Ayuda/Index.tsx');
    });
});
