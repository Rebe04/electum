<?php

declare(strict_types=1);

namespace App\Support;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;

/**
 * Filtro de lo que sale hacia Sentry (RNF-11): sin datos personales. De la petición solo quedan
 * el método y la ruta sin parámetros; en los mensajes se enmascaran los números de 5 o más
 * cifras (cédulas, teléfonos), los correos y los valores de las consultas SQL.
 */
final class MonitoreoErrores
{
    public static function evento(Event $evento, ?EventHint $pista = null): Event
    {
        $evento->setUser(null);
        $evento->setExtra([]);

        $peticion = $evento->getRequest();
        $evento->setRequest(array_filter([
            'method' => $peticion['method'] ?? null,
            'url' => isset($peticion['url']) && is_string($peticion['url']) ? self::sinParametros($peticion['url']) : null,
        ]));

        foreach ($evento->getExceptions() as $excepcion) {
            $excepcion->setValue(self::enmascarar($excepcion->getValue()));
        }

        $mensaje = $evento->getMessage();

        if ($mensaje !== null) {
            $formateado = $evento->getMessageFormatted();
            $evento->setMessage(self::enmascarar($mensaje), [], $formateado === null ? null : self::enmascarar($formateado));
        }

        return $evento;
    }

    public static function miga(Breadcrumb $miga): ?Breadcrumb
    {
        if (str_starts_with($miga->getCategory(), 'cache')) {
            return null;
        }

        $miga = $miga->withoutMetadata('bindings');

        foreach ($miga->getMetadata() as $clave => $valor) {
            if (is_string($valor)) {
                $miga = $miga->withMetadata($clave, $clave === 'url' ? self::sinParametros($valor) : self::enmascarar($valor));
            }
        }

        $mensaje = $miga->getMessage();

        return $mensaje === null ? $miga : $miga->withMessage(self::enmascarar($mensaje));
    }

    /** Cédulas, teléfonos, correos y los valores que PostgreSQL y Laravel copian en sus mensajes. */
    public static function enmascarar(string $texto): string
    {
        return (string) preg_replace(
            [
                '/\(Connection: [^,)]*, (?:Host: [^,)]*, Port: [^,)]*, Database: [^,)]*, )?SQL: .*\)\s*$/s',
                '/=\([^)]*\)/',
                '/[^\s@()<>,;:"\']+@[^\s@()<>,;:"\']+\.[a-z]{2,}/i',
                '/(?<!SQLSTATE\[)\d{5,}/',
            ],
            ['(SQL omitido)', '=(…)', '[correo]', '[número]'],
            $texto,
        );
    }

    private static function sinParametros(string $url): string
    {
        return explode('?', $url, 2)[0];
    }
}
