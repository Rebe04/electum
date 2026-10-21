<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Actions\Almacen\BuscarPersona;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Usuario;
use App\Queries\Tenencias;
use App\Support\Almacen\PersonaEnAlmacen;
use App\Support\Normalizador;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * La búsqueda por cédula de las pantallas de entrega y devolución (RF-ALM-05): `?cedula=` en la
 * misma página, con recarga parcial de `persona`. Cada búsqueda queda auditada.
 */
trait BuscaPersonaAlmacen
{
    /**
     * La persona para la pantalla; null sin búsqueda. Una cédula inválida vuelve a la página sin
     * buscar, con el error en el campo.
     *
     * @return array{cedula: string, encontrada: bool, tipo: string|null, nombre: string|null, etiqueta: string|null, lugar: string|null, tenencias: list<array{insumo_id: int, nombre: string, unidad: string, cantidad: int, activo: bool}>}|RedirectResponse|null
     */
    private function personaBuscada(Request $request, BuscarPersona $buscar, Tenencias $tenencias): array|RedirectResponse|null
    {
        if (! $request->filled('cedula')) {
            return null;
        }

        $cedula = Normalizador::cedula($request->query('cedula'));

        if (preg_match('/^\d{3,11}$/', $cedula) !== 1) {
            return redirect($request->url())->withErrors(['cedula' => __('validation.digits_between', ['attribute' => __('validation.attributes.cedula'), 'min' => 3, 'max' => 11])]);
        }

        /** @var Usuario $quien */
        $quien = $request->user();
        $persona = $buscar->auditada($quien, $cedula);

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
