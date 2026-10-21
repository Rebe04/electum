<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Actions\Almacen\BuscarPersona;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Queries\Tenencias;
use App\Support\Almacen\PersonaEnAlmacen;
use Illuminate\Http\Request;

/**
 * La persona buscada por cédula en entregas y devoluciones (RF-ALM-05). La búsqueda es un POST
 * (BuscarPersonaAlmacenController) que la audita y guarda la cédula en la sesión; las pantallas la
 * leen de ahí sin volver a auditar, así un error de validación o recargar no la pierden. Se olvida
 * al guardar el movimiento.
 */
trait BuscaPersonaAlmacen
{
    public const string SESION = 'almacen.cedula';

    /**
     * La persona de la última búsqueda; null sin búsqueda.
     *
     * @return array{cedula: string, encontrada: bool, tipo: string|null, nombre: string|null, etiqueta: string|null, lugar: string|null, tenencias: list<array{insumo_id: int, nombre: string, unidad: string, cantidad: int, activo: bool}>}|null
     */
    private function personaBuscada(Request $request, BuscarPersona $buscar, Tenencias $tenencias): ?array
    {
        $cedula = $request->session()->get(self::SESION);

        if (! is_string($cedula) || preg_match('/^\d{3,11}$/', $cedula) !== 1) {
            return null;
        }

        $persona = $buscar->handle($cedula);

        return [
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
