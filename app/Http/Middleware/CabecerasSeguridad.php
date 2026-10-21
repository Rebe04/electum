<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/** Cabeceras de seguridad en todas las respuestas (RNF-04, RF-SIS-03). */
final class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        // Mismo nonce para las etiquetas de Vite y para la cabecera CSP (spatie/laravel-csp).
        if (app()->bound('csp-nonce')) {
            Vite::useCspNonce((string) app('csp-nonce'));
        }

        $response = $next($request);

        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);

        // Las respuestas de error no se guardan en caché (doc 03 §8).
        if ($response->getStatusCode() >= 400) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        if (app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
