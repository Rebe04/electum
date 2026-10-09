<?php

declare(strict_types=1);

namespace App\Actions\Usuarios;

/**
 * Contraseña temporal legible "xxxxx-xxxxx" sin caracteres confusos (RF-AUT-07).
 */
final class GenerarClaveTemporal
{
    public const ALFABETO = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function handle(): string
    {
        $bytes = random_bytes(10);
        $clave = '';

        for ($i = 0; $i < 10; $i++) {
            $clave .= self::ALFABETO[ord($bytes[$i]) % strlen(self::ALFABETO)];
        }

        return substr($clave, 0, 5).'-'.substr($clave, 5);
    }
}
