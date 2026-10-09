<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Carga un archivo de config/ con variables de entorno cambiadas (o quitadas con null),
 * sin depender del .env local, y deja el entorno como estaba.
 */
final class Entorno
{
    /**
     * @param  array<string, string|null>  $variables
     * @return array<string, mixed>
     */
    public static function config(string $archivo, array $variables): array
    {
        $guardado = [];

        foreach ($variables as $nombre => $valor) {
            $guardado[$nombre] = [$_SERVER[$nombre] ?? null, $_ENV[$nombre] ?? null, getenv($nombre)];
            self::fijar($nombre, $valor, $valor, $valor);
        }

        try {
            /** @var array<string, mixed> */
            return require dirname(__DIR__, 2)."/config/{$archivo}.php";
        } finally {
            foreach ($guardado as $nombre => [$servidor, $entorno, $proceso]) {
                self::fijar($nombre, $servidor, $entorno, is_string($proceso) ? $proceso : null);
            }
        }
    }

    private static function fijar(string $nombre, mixed $servidor, mixed $entorno, ?string $proceso): void
    {
        if ($servidor === null) {
            unset($_SERVER[$nombre]);
        } else {
            $_SERVER[$nombre] = $servidor;
        }

        if ($entorno === null) {
            unset($_ENV[$nombre]);
        } else {
            $_ENV[$nombre] = $entorno;
        }

        putenv($proceso === null ? $nombre : "{$nombre}={$proceso}");
    }
}
