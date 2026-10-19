<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Manifest de la PWA (RF-SIS-04): el nombre de la campaña (APP_NAME) sale de la configuración del
 * servidor, sin recompilar. Público: el navegador lo pide para instalar la app.
 */
final class ManifestController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $nombre = (string) config('app.name');

        return response()->json([
            'name' => $nombre,
            'short_name' => $nombre,
            'lang' => 'es-CO',
            'display' => 'standalone',
            'start_url' => '/',
            'scope' => '/',
            'background_color' => '#0A0F2C',
            'theme_color' => '#0A0F2C',
            'icons' => [['src' => '/icono.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any']],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
