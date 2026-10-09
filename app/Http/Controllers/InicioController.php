<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Support\MenuPrincipal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class InicioController extends Controller
{
    /** RF-SIS-07: la pantalla de inicio es la primera del menú del rol (Mi cuenta siempre está). */
    public function __invoke(Request $request, MenuPrincipal $menu): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return redirect($menu->para($usuario)[0]['href']);
    }
}
