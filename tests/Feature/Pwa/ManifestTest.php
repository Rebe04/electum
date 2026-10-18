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
                'icons' => [['src' => '/icono.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any']],
            ]);
    });

    it('no abre sesión ni manda cookies', function () {
        $respuesta = get('/manifest.webmanifest')->assertOk();

        expect($respuesta->headers->getCookies())->toBe([]);
    });

    it('las páginas enlazan el manifest', function () {
        ingresarComo(Usuario::factory()->admin()->create())->get(route('cuenta'))
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false);
    });
});
