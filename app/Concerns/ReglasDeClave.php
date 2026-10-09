<?php

declare(strict_types=1);

namespace App\Concerns;

use Illuminate\Validation\Rules\Password;

/** Reglas de una contraseña nueva (RF-AUT-05): la política es `Password::defaults()`, definida en AppServiceProvider. */
trait ReglasDeClave
{
    /** @return array<int, mixed> */
    protected function reglasClave(): array
    {
        return ['required', 'string', Password::default()];
    }
}
