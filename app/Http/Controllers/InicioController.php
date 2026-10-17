<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Support\MenuPrincipal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class InicioController extends Controller
{
    /** RF-SIS-07: la pantalla de entrada del rol. */
    public function __invoke(Request $request, MenuPrincipal $menu): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return redirect($menu->entrada($usuario));
    }
}
