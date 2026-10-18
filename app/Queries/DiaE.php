<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Candidato;
use App\Models\ReporteMesa;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;

/** Datos del testigo el Día E (RF-DIA-01…03). */
final class DiaE
{
    /** Su testigo activo, con puesto, municipio y responsabilidad (RF-DIA-01); null si no lo tiene. */
    public function testigoDe(Usuario $usuario): ?Testigo
    {
        return Testigo::query()
            ->activos()
            ->where('usuario_id', $usuario->id)
            ->with(['puesto.municipio', 'responsabilidad'])
            ->first();
    }

    /**
     * Mesas que puede reportar: las asignadas; si no tiene, las del puesto; si el puesto no tiene
     * mesas definidas, null (sin límite, RF-DIA-01).
     *
     * @return list<int>|null
     */
    public function mesasPermitidas(Testigo $testigo): ?array
    {
        if ($testigo->mesas !== null && $testigo->mesas !== []) {
            return $testigo->mesas;
        }

        $mesas = $testigo->puesto->mesas;

        return $mesas === null || $mesas < 1 ? null : range(1, $mesas);
    }

    /**
     * Sus reportes del puesto actual, por número de mesa (RF-DIA-02).
     *
     * @return Collection<int, ReporteMesa>
     */
    public function reportesPropios(Testigo $testigo): Collection
    {
        return ReporteMesa::query()
            ->where('testigo_id', $testigo->id)
            ->where('puesto_id', $testigo->puesto_id)
            ->orderBy('mesa')
            ->get();
    }

    /** Su reporte de esa mesa en el puesto actual, con los votos en el orden del tarjetón (RF-DIA-03). */
    public function reporteDeMesa(Testigo $testigo, int $mesa): ?ReporteMesa
    {
        return ReporteMesa::query()
            ->where('testigo_id', $testigo->id)
            ->where('puesto_id', $testigo->puesto_id)
            ->where('mesa', $mesa)
            ->with(['votos' => fn ($q) => $q->join('candidatos', 'candidatos.id', '=', 'reporte_votos.candidato_id')
                ->orderBy('candidatos.orden')->orderBy('candidatos.id')
                ->select('reporte_votos.*')])
            ->first();
    }

    /** @return Collection<int, Candidato> */
    public function candidatosActivos(): Collection
    {
        return Candidato::query()->activos()->get(['id', 'nombre']);
    }
}
