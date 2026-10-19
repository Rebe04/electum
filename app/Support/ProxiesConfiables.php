<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

/**
 * Proxies de los que se acepta X-Forwarded-* (RNF-12): el Nginx local siempre y, con
 * DETRAS_DE_CLOUDFLARE, los rangos de Cloudflare. Desde otra dirección la cabecera se ignora y la
 * IP es la de la conexión, así nadie se pone otra IP para burlar los límites de ingreso.
 */
final class ProxiesConfiables
{
    /**
     * Rangos publicados por Cloudflare (https://www.cloudflare.com/ips/), revisados el 2026-10-19.
     * Si Cloudflare los cambia, se actualizan aquí (doc 09 §7.3).
     */
    public const array CLOUDFLARE = [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /** @return list<string> */
    public static function lista(): array
    {
        return config('campana.detras_de_cloudflare') === true
            ? ['127.0.0.1', ...self::CLOUDFLARE]
            : ['127.0.0.1'];
    }

    public static function aplicar(): void
    {
        TrustProxies::at(self::lista());
        // Solo la IP y el esquema: Cloudflare deja pasar un X-Forwarded-Host del cliente, y con él
        // se podría cambiar el dominio de los enlaces y las redirecciones.
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
    }
}
