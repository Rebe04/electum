<?php

declare(strict_types=1);

namespace App\Support\Almacen;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * La cédula buscada en entregas y devoluciones (RF-ALM-05) vale solo para la pantalla que la buscó:
 * se guarda en la sesión con una marca al azar que viaja en la dirección de esa pantalla (nunca la
 * cédula). Recargar o volver por un error del formulario conservan la marca; entrar de nuevo desde
 * el menú o los botones llega sin ella y la pantalla sale vacía.
 */
final class BusquedaPersona
{
    public const string SESION = 'almacen.busqueda';

    public const string ENTREGA = 'almacen.entregas.create';

    public const string DEVOLUCION = 'almacen.devoluciones.create';

    /** Guarda la búsqueda (reemplaza la anterior) y devuelve la dirección de la pantalla con su marca. */
    public static function guardar(Session $sesion, string $pantalla, string $cedula): string
    {
        $marca = Str::random(32);
        $sesion->put(self::SESION, ['pantalla' => $pantalla, 'marca' => $marca, 'cedula' => $cedula]);

        return route($pantalla, ['busqueda' => $marca]);
    }

    /** La cédula buscada si la dirección trae la marca de la última búsqueda de esa pantalla. */
    public static function cedula(Request $request, string $pantalla): ?string
    {
        $busqueda = $request->session()->get(self::SESION);
        $marca = $request->query('busqueda');

        if (! is_array($busqueda) || ! is_string($marca) || ($busqueda['pantalla'] ?? null) !== $pantalla
            || ! is_string($busqueda['marca'] ?? null) || ! hash_equals($busqueda['marca'], $marca)) {
            return null;
        }

        $cedula = $busqueda['cedula'] ?? null;

        return is_string($cedula) && preg_match('/^\d{3,11}$/', $cedula) === 1 ? $cedula : null;
    }

    /**
     * Adónde vuelve un error del formulario: la pantalla con la marca que envió (`busqueda`) si
     * sigue siendo la última búsqueda de esa pantalla; si no (otra pestaña buscó después), la
     * pantalla vacía, para no mostrar a otra persona con lo que se escribió.
     */
    public static function url(Request $request, string $pantalla): string
    {
        $busqueda = $request->session()->get(self::SESION);
        $marca = $request->input('busqueda');

        return is_string($marca) && is_array($busqueda) && ($busqueda['pantalla'] ?? null) === $pantalla
            && is_string($busqueda['marca'] ?? null) && hash_equals($busqueda['marca'], $marca)
            ? route($pantalla, ['busqueda' => $marca])
            : route($pantalla);
    }

    /** La marca de la búsqueda que muestra la pantalla (la que viene en su dirección). */
    public static function marca(Request $request): ?string
    {
        $marca = $request->query('busqueda');

        return is_string($marca) ? $marca : null;
    }

    public static function olvidar(Session $sesion): void
    {
        $sesion->forget(self::SESION);
    }
}
