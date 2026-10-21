<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Enlace "Avisar por WhatsApp" (RF-AGE-06): abre WhatsApp con el número colombiano y el mensaje
 * escrito. La app no envía nada; la persona revisa y envía.
 */
final class WhatsApp
{
    public static function enlace(?string $telefono, string $mensaje): ?string
    {
        if ($telefono === null || preg_match('/^\d{7,10}$/', $telefono) !== 1) {
            return null;
        }

        return 'https://wa.me/57'.$telefono.'?text='.rawurlencode($mensaje);
    }
}
