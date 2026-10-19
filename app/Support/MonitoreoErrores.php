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
    /** Contextos que se envían: descripción del sistema y de PHP, sin datos de la petición. */
    private const array CONTEXTOS = ['runtime', 'os', 'trace'];

    /** Metadatos de las migas que nunca salen: valores de SQL y la consulta o el fragmento de una URL. */
    private const array SIN_ENVIAR = ['bindings', 'http.query', 'http.fragment'];

    public static function evento(Event $evento, ?EventHint $pista = null): Event
    {
        $evento->setUser(null);
        $evento->setExtra([]);

        // Solo los contextos técnicos; otros (p. ej. el de Context:: de Laravel) podrían llevar datos.
        foreach (array_keys($evento->getContexts()) as $contexto) {
            if (! in_array($contexto, self::CONTEXTOS, true)) {
                $evento->setContext($contexto, ['omitido' => true]);
            }
        }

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

        foreach ($miga->getMetadata() as $clave => $valor) {
            // Los logs traen su contexto (arreglos con cualquier dato); los valores de SQL y la
            // consulta de una URL tampoco salen. Lo demás se enmascara.
            $miga = match (true) {
                str_starts_with($miga->getCategory(), 'log') || in_array($clave, self::SIN_ENVIAR, true) => $miga->withoutMetadata($clave),
                $clave === 'url' && is_string($valor) => $miga->withMetadata($clave, self::sinParametros($valor)),
                is_string($valor) || is_int($valor) => $miga->withMetadata($clave, self::enmascarar((string) $valor)),
                is_float($valor) || is_bool($valor) || $valor === null => $miga,
                default => $miga->withoutMetadata($clave),
            };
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
                '/(?<!SQLSTATE\[)\d(?:[ .\-]?\d){4,}/',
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
