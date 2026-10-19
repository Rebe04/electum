<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use App\Support\Mapas;
use App\Support\MunicipioPredeterminado;
use Inertia\Inertia;
use Inertia\Response;

final class ListaController extends Controller
{
    /** RF-LIS-01: los tres catálogos y los candidatos (RF-LIS-06) con sus usos, y los municipios para cargar puestos y barrios. */
    public function index(Mapas $mapas): Response
    {
        return Inertia::render('Listas/Index', [
            'puestos' => Puesto::query()->paraListas()->get()->map(fn (Puesto $puesto): array => [
                'id' => $puesto->id,
                'nombre' => $puesto->nombre,
                'activo' => $puesto->activo,
                'municipio_id' => $puesto->municipio_id,
                'municipio' => $puesto->municipio?->etiqueta,
                'mesas' => $puesto->mesas,
                'usos' => $puesto->usos,
                'testigos' => $puesto->testigos_activos,
            ]),
            'barrios' => Barrio::query()->paraListas()->get()->map(fn (Barrio $barrio): array => [
                'id' => $barrio->id,
                'nombre' => $barrio->nombre,
                'activo' => $barrio->activo,
                'municipio_id' => $barrio->municipio_id,
                'municipio' => $barrio->municipio->etiqueta,
                'usos' => $barrio->usos,
            ]),
            'responsabilidades' => Responsabilidad::query()->paraListas()->get()->map(fn (Responsabilidad $responsabilidad): array => [
                'id' => $responsabilidad->id,
                'nombre' => $responsabilidad->nombre,
                'activo' => $responsabilidad->activo,
                'testigos' => $responsabilidad->testigos_activos,
            ]),
            'candidatos' => Candidato::query()->paraListas()->get()->map(fn (Candidato $candidato): array => [
                'id' => $candidato->id,
                'nombre' => $candidato->nombre,
                'activo' => $candidato->activo,
                'usos' => $candidato->usos,
            ]),
            // La lista completa no cambia: el navegador la conserva entre visitas.
            'municipios' => Inertia::once(fn () => Municipio::query()->orderBy('departamento')->orderBy('nombre')->get(['id', 'departamento', 'nombre'])),
            'municipio_predeterminado' => MunicipioPredeterminado::id(),
            // RF-LIS-07: municipios con mapa de barrios o veredas, para cargar sus nombres oficiales.
            'oficiales' => array_map(fn (array $m): array => [
                'municipio' => "{$m['departamento']}/{$m['municipio']}",
                'nombre' => $m['municipio'],
                'barrios' => count($mapas->zonas($m['departamento'], $m['municipio'], 'barrios') ?? []),
                'veredas' => count($mapas->zonas($m['departamento'], $m['municipio'], 'veredas') ?? []),
            ], $mapas->municipiosConMapa()),
        ]);
    }
}
