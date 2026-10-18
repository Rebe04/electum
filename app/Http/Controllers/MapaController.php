<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Rol;
use App\Models\Usuario;
use App\Queries\MapaCampana;
use App\Support\FiltrosMapa;
use App\Support\Mapas;
use App\Support\Mapas\Ubicador;
use App\Support\MunicipioPredeterminado;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MapaController extends Controller
{
    /**
     * RF-MAP-01…04: mapa de la campaña del alcance, con los niveles que tiene el municipio
     * predeterminado. Los trazados son archivos estáticos que la página pide aparte.
     */
    public function index(Request $request, Mapas $mapas, MapaCampana $mapa): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $filtros = FiltrosMapa::desde($request, $quien);
        $municipio = MunicipioPredeterminado::municipio();

        $niveles = array_map(fn (array $nivel): array => [
            ...$nivel,
            'titulo' => __("mapa.niveles.{$nivel['clave']}", ['departamento' => $municipio->departamento, 'municipio' => $municipio->nombre]),
        ], $mapas->niveles($municipio->departamento, $municipio->nombre));

        $claves = array_column($niveles, 'clave');
        $pedido = $request->query('nivel');

        return Inertia::render('Mapa/Index', [
            'nivel' => in_array($pedido, $claves, true) ? $pedido : ($claves[0] ?? null),
            'niveles' => $niveles,
            'municipio' => ['departamento' => $municipio->departamento, 'nombre' => $municipio->nombre],
            'filtros' => $filtros->toArray(),
            'datos' => $mapa->datos($quien, $filtros, $municipio, Ubicador::de($mapas, $municipio->departamento, $municipio->nombre)),
            'coordinadores' => $quien->rol === Rol::Admin
                ? Usuario::query()->deRol(Rol::Coordinador)->orderByRaw('lower(codigo)')->get(['id', 'codigo', 'nombre', 'activo'])
                : [],
            'lideres' => FiltrosMapa::lideres($quien, $filtros->coordinador)->orderByRaw('lower(codigo)')->get(['id', 'codigo', 'nombre', 'activo']),
        ]);
    }
}
