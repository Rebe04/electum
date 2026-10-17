<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\Rol;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Usuario;
use App\Support\Colacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Opciones de los filtros de Registros e Informes (RF-REF-11, RF-INF-01): municipios usados en
 * referidos o puestos, barrios y puestos (también inactivos: filtran lo ya registrado), líderes
 * del alcance (sup.) sin testigos, encuestadores ni soporte, y coordinadores (admin).
 */
final class CatalogosDeFiltros
{
    /** @return array<string, mixed> */
    public function para(Usuario $quien): array
    {
        // Un EXISTS por municipio (índice) en vez de recorrer todos los referidos.
        $usados = fn (Builder $municipios) => $municipios
            ->whereExists(fn (QueryBuilder $q) => $q->selectRaw('1')->from('referidos')->whereColumn('referidos.municipio_id', 'municipios.id'))
            ->orWhereExists(fn (QueryBuilder $q) => $q->selectRaw('1')->from('puestos')->whereColumn('puestos.municipio_id', 'municipios.id'));

        return [
            'municipios' => Municipio::query()->where($usados)->alfabetico()->get(['id', 'departamento', 'nombre']),
            'barrios' => Barrio::query()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'activo']),
            'puestos' => Puesto::query()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'municipio_id', 'activo']),
            'lideres' => $quien->rol->esSupervisor()
                ? Usuario::query()->visiblePara($quien)
                    ->whereNotIn('rol', [Rol::Testigo->value, Rol::Encuestador->value])
                    ->where('soporte', false)
                    ->orderByRaw('lower(codigo)')
                    ->get(['id', 'codigo', 'nombre', 'rol', 'activo'])
                : [],
            'coordinadores' => $quien->rol === Rol::Admin
                ? Usuario::query()->deRol(Rol::Coordinador)->orderByRaw('lower(codigo)')->get(['id', 'codigo', 'nombre', 'activo'])
                : [],
        ];
    }
}
