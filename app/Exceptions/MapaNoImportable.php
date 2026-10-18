<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Una entrada de `mapas:importar` que no se puede convertir; el mensaje ya va listo para mostrar. */
class MapaNoImportable extends RuntimeException {}
