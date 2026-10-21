<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Actions\Almacen\BuscarPersona;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Queries\Tenencias;
use App\Support\Almacen\BusquedaPersona;
use App\Support\Almacen\PersonaEnAlmacen;
use Illuminate\Http\Request;

/**
 * La persona buscada por cédula en entregas y devoluciones (RF-ALM-05). La búsqueda es un POST
 * (BuscarPersonaAlmacenController) que la audita y la guarda en la sesión con una marca que viaja
 * en la dirección de la pantalla (BusquedaPersona); la pantalla la lee de ahí sin volver a auditar.
 * Se olvida al guardar el movimiento.
 */
trait BuscaPersonaAlmacen
{
    /**
     * La persona de la búsqueda de esta pantalla; null sin búsqueda o al entrar sin su marca.
     *
     * @return array{busqueda: string|null, cedula: string, encontrada: bool, tipo: string|null, nombre: string|null, etiqueta: string|null, lugar: string|null, tenencias: list<array{insumo_id: int, nombre: string, unidad: string, cantidad: int, activo: bool}>}|null
     */
    private function personaBuscada(Request $request, string $pantalla, BuscarPersona $buscar, Tenencias $tenencias): ?array
    {
        $cedula = BusquedaPersona::cedula($request, $pantalla);

        if ($cedula === null) {
            return null;
        }

        $persona = $buscar->handle($cedula);

        return [
            // La pantalla la devuelve al guardar: un error vuelve a esta misma búsqueda.
            'busqueda' => BusquedaPersona::marca($request),
            'cedula' => $cedula,
            'encontrada' => $persona !== null,
            'tipo' => $persona?->tipo->value,
            'nombre' => $persona?->nombre,
            'etiqueta' => $persona === null ? null : $this->etiquetaDe($persona),
            'lugar' => $persona === null ? null : $this->lugarDe($persona),
            'tenencias' => $tenencias->paraPantalla($cedula),
        ];
    }

    private function etiquetaDe(PersonaEnAlmacen $persona): string
    {
        return $persona->rol === null ? $persona->tipo->etiqueta() : "{$persona->tipo->etiqueta()} · {$persona->rol}";
    }

    /** "Barrio · Municipio (Departamento)", lo que haya; null sin lugar. */
    private function lugarDe(PersonaEnAlmacen $persona): ?string
    {
        $barrio = $persona->barrioId === null ? $persona->barrioTexto : Barrio::query()->whereKey($persona->barrioId)->value('nombre');
        $municipio = $persona->municipioId === null ? null : Municipio::query()->find($persona->municipioId)?->etiqueta;
        $partes = array_filter([$barrio, $municipio], fn (?string $p): bool => $p !== null && $p !== '');

        return $partes === [] ? null : implode(' · ', $partes);
    }
}
