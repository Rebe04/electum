<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Clave guardada por el sistema anterior (RF-SIS-10, doc 10 §3): `scrypt$<sal>$<clave derivada>`,
 * ambas en base64 (16 y 64 bytes), con N = 16384, r = 8, p = 1. Los parámetros son fijos: nunca se
 * leen del hash, así un hash alterado no puede pedir más memoria ni tiempo.
 */
final class ClaveHeredada
{
    private const string PREFIJO = 'scrypt$';

    public static function esHeredada(string $hash): bool
    {
        return str_starts_with($hash, self::PREFIJO);
    }

    public static function verificar(string $clave, string $hash): bool
    {
        $partes = explode('$', $hash);

        if (count($partes) !== 3 || $partes[0] !== 'scrypt') {
            return false;
        }

        $sal = base64_decode($partes[1], true);
        $esperada = base64_decode($partes[2], true);

        if ($sal === false || $esperada === false || strlen($sal) !== 16 || strlen($esperada) !== 64) {
            return false;
        }

        return hash_equals($esperada, Scrypt::derivar($clave, $sal, 16384, 8, 1, 64));
    }
}
