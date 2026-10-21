<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Queries\Existencias;
use Inertia\Inertia;
use Inertia\Response;

final class AlmacenController extends Controller
{
    /** RF-ALM-02: existencias de la bodega (admin y almacenista); no se audita. */
    public function index(Existencias $existencias): Response
    {
        $filas = $existencias->filas();

        return Inertia::render('Almacen/Index', [
            'insumos' => $filas,
            'cifras' => $existencias->cifras($filas),
        ]);
    }
}
