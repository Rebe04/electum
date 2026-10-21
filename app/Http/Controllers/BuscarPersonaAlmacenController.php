<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Almacen\BuscarPersona;
use App\Http\Controllers\Concerns\BuscaPersonaAlmacen;
use App\Models\Usuario;
use App\Support\Normalizador;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class BuscarPersonaAlmacenController extends Controller
{
    use BuscaPersonaAlmacen;

    /**
     * RF-ALM-05: busca la cédula exacta, audita la búsqueda (`throttle:buscar-cedula-almacen`) y la
     * deja en la sesión para la pantalla de entrega o devolución.
     */
    public function __invoke(Request $request, BuscarPersona $buscar): RedirectResponse
    {
        // Vuelve a la pantalla que buscó, sin depender de la URL anterior de la sesión.
        $pantalla = $request->input('pantalla') === 'devolucion' ? 'almacen.devoluciones.create' : 'almacen.entregas.create';
        $request->merge(['cedula' => Normalizador::cedula($request->input('cedula'))]);
        $validador = Validator::make($request->only('cedula'), ['cedula' => ['required', 'digits_between:3,11']]);

        if ($validador->fails()) {
            return to_route($pantalla)->withErrors($validador);
        }

        $cedula = (string) $request->input('cedula');

        /** @var Usuario $quien */
        $quien = $request->user();
        $buscar->auditada($quien, $cedula);
        $request->session()->put(self::SESION, $cedula);

        return to_route($pantalla);
    }
}
