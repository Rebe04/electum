<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Insumo;
use App\Queries\MapaEntregas;
use App\Support\Mapas;
use App\Support\Mapas\Ubicador;
use App\Support\MunicipioPredeterminado;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MapaEntregasController extends Controller
{
    /** RF-ALM-10: dónde quedaron los insumos entregados (admin); no se audita. */
    public function __invoke(Request $request, Mapas $mapas, MapaEntregas $mapa): Response
    {
        $municipio = MunicipioPredeterminado::municipio();
        $pedido = filter_var($request->query('insumo'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $insumo = $pedido === false ? null : Insumo::query()->whereKey($pedido)->value('id');

        $niveles = array_map(fn (array $nivel): array => [
            ...$nivel,
            'titulo' => __("mapa.niveles.{$nivel['clave']}", ['departamento' => $municipio->departamento, 'municipio' => $municipio->nombre]),
        ], $mapas->niveles($municipio->departamento, $municipio->nombre));

        return Inertia::render('Almacen/Mapa', [
            'niveles' => $niveles,
            'municipio' => ['departamento' => $municipio->departamento, 'nombre' => $municipio->nombre],
            'insumo' => $insumo,
            'insumos' => Insumo::query()->alfabetico()->get(['id', 'nombre']),
            'datos' => $mapa->datos($insumo, $municipio, Ubicador::de($mapas, $municipio->departamento, $municipio->nombre)),
        ]);
    }
}
