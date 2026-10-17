<?php

declare(strict_types=1);

namespace App\Listeners;

use Illuminate\Console\Events\CommandStarting;

/**
 * RF-SIS-05: mientras corre backup:run, el volcado de la base y el zip sin cifrar existen en el
 * directorio temporal; se crean solo legibles por el usuario del servidor (0600 y 0700).
 */
final class ProtegerTemporalesDelRespaldo
{
    public function handle(CommandStarting $event): void
    {
        if ($event->command === 'backup:run') {
            umask(0077);
        }
    }
}
