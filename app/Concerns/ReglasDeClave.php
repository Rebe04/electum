<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Validation\Rules\Password;

/** Reglas de una contraseña nueva (RF-AUT-05), con la política de `Password::defaults()`. */
trait ReglasDeClave
{
    /** @return array<int, mixed> */
    protected function reglasClave(): array
    {
        return ['required', 'string', Password::default()];
    }
}
