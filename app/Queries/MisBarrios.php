<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use App\Support\Colacion;
use App\Support\PreguntasConsulta;
use Illuminate\Database\Eloquent\Builder;

/**
 * Mis barrios del encuestador (RF-CON-11): sus consultas abiertas con asignaciones suyas, las
 * preguntas con sus opciones y, por barrio asignado, su meta y sus respuestas no anuladas. Solo su
 * propio avance: nunca resultados ni el avance de otros (RN-18).
 */
final class MisBarrios
{
    /** @return array{consultas: array<int, array{id: int, nombre: string, preguntas: list<array{id: int, texto: string, opciones: list<array{id: int, texto: string}>}>, barrios: array<int, array{id: int, nombre: string, meta: int, hechas: int}>}>} */
    public function de(Usuario $encuestador): array
    {
        $asignaciones = ConsultaAsignacion::query()
            ->join('barrios', 'barrios.id', '=', 'consulta_asignaciones.barrio_id')
            ->where('consulta_asignaciones.encuestador_id', $encuestador->id)
            ->whereHas('consulta', fn (Builder $q) => $q->abiertas())
            ->orderByRaw(Colacion::sinMayusculas('barrios.nombre'))
            ->orderBy('barrios.id')
            ->get(['consulta_asignaciones.*', 'barrios.nombre as barrio_nombre']);

        if ($asignaciones->isEmpty()) {
            return ['consultas' => []];
        }

        $consultas = Consulta::query()->with('preguntas.opciones')->whereKey($asignaciones->pluck('consulta_id')->unique()->all())
            ->orderByDesc('creada_en')->orderByDesc('id')->get();
        $hechas = ConsultaRespuesta::query()->validas()
            ->where('encuestador_id', $encuestador->id)
            ->whereIn('consulta_id', $consultas->modelKeys())
            ->groupBy('consulta_id', 'barrio_id')
            ->selectRaw('consulta_id, barrio_id, count(*) as n')
            ->toBase()->get()
            ->mapWithKeys(fn (object $f): array => ["{$f->consulta_id}:{$f->barrio_id}" => (int) $f->n]);

        return ['consultas' => $consultas->map(fn (Consulta $c): array => [
            'id' => $c->id,
            'nombre' => $c->nombre,
            'preguntas' => PreguntasConsulta::enCampo($c),
            'barrios' => $asignaciones->where('consulta_id', $c->id)
                ->map(fn (ConsultaAsignacion $a): array => [
                    'id' => $a->barrio_id,
                    'nombre' => (string) $a->getAttribute('barrio_nombre'),
                    'meta' => $a->meta,
                    'hechas' => $hechas->get("{$c->id}:{$a->barrio_id}", 0),
                ])->values()->all(),
        ])->values()->all()];
    }
}
