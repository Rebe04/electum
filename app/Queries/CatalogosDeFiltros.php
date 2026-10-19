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
        // IN (no EXISTS): con pocos municipios usados, PostgreSQL resolvía cada EXISTS recorriendo
        // todos los referidos (1.105 recorridos). Con IN lee el índice de municipio una sola vez.
        $usados = fn (Builder $municipios) => $municipios
            ->whereIn('id', fn (QueryBuilder $q) => $q->select('municipio_id')->from('referidos'))
            ->orWhereIn('id', fn (QueryBuilder $q) => $q->select('municipio_id')->from('puestos'));

        return [
            'municipios' => Municipio::query()->where($usados)->alfabetico()->get(['id', 'departamento', 'nombre']),
            'barrios' => Barrio::query()->orderByRaw(Colacion::es('nombre'))->get(['id', 'nombre', 'activo', 'municipio_id']),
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
