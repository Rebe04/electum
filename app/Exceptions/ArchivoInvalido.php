<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Archivo de importación que no se puede leer (RF-IMP-02, RF-IMP-03); el mensaje ya va traducido. */
final class ArchivoInvalido extends RuntimeException {}
