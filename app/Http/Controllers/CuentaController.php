<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

final class CuentaController extends Controller
{
    /** RF-CTA-01: los datos vienen en `auth.user`; el cambio de contraseña usa `clave.update`. */
    public function show(): Response
    {
        return Inertia::render('Cuenta/Show');
    }
}
