<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Usuarios\CargarUsuariosMasivo;
use App\Http\Requests\Usuarios\CargaMasivaUsuariosRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Carga masiva de usuarios (RF-USU-04): las credenciales se muestran una sola vez (flash `creados`). */
final class CargaMasivaUsuarioController extends Controller
{
    /** Tiempo máximo de la petición: cifrar hasta 1000 claves temporales (ADR-09). */
    private const int SEGUNDOS = 120;

    public function __invoke(CargaMasivaUsuariosRequest $request, CargarUsuariosMasivo $cargar): RedirectResponse
    {
        set_time_limit(self::SEGUNDOS);

        Inertia::flash('creados', $cargar->handle($request->user(), $request->lineas()));

        return back();
    }
}
