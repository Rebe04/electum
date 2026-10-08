<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Configuración de la campaña que impide operar (RN-13). */
class ConfiguracionInvalida extends RuntimeException {}
