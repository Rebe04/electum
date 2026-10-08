<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Contraseña temporal legible "xxxxx-xxxxx" sin caracteres confusos (RF-AUT-07, auth.js:35).
 */
final class ClaveTemporal
{
    public const ALFABETO = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function generar(): string
    {
        $bytes = random_bytes(10);
        $clave = '';

        for ($i = 0; $i < 10; $i++) {
            $clave .= self::ALFABETO[ord($bytes[$i]) % strlen(self::ALFABETO)];
        }

        return substr($clave, 0, 5).'-'.substr($clave, 5);
    }
}
