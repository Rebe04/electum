<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Error de negocio con mensaje literal del legado (HttpError de util.js:4).
 * Es la única forma de responder un mensaje al usuario: no usar abort($status, $mensaje).
 * El formato (JSON, Inertia o página) lo decide App\Exceptions\Respuestas (doc 03 §8).
 */
class ErrorNegocio extends RuntimeException
{
    /**
     * @param  list<string>  $errores
     */
    public function __construct(
        string $mensaje,
        public readonly int $status = 400,
        public readonly ?string $codigo = null,
        public readonly array $errores = [],
    ) {
        parent::__construct($mensaje);
    }
}
