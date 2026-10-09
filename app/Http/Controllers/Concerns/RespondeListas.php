<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Respuestas de los formularios de Listas (RF-LIS): vuelven a la página con un aviso. */
trait RespondeListas
{
    /** @param  array{creados: int, repetidos: int}  $resultado */
    private function agregados(array $resultado): RedirectResponse
    {
        $clave = $resultado['repetidos'] > 0 ? 'listas.agregados_repetidos' : 'listas.agregados';

        return $this->aviso(__($clave, $resultado));
    }

    private function aviso(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => $mensaje]);

        return back();
    }
}
