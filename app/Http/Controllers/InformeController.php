<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TipoInforme;
use App\Models\Usuario;
use App\Queries\CatalogosDeFiltros;
use App\Queries\Informes;
use App\Support\FiltrosInforme;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class InformeController extends Controller
{
    /** En pantalla; el Excel trae todas (RF-INF-03). */
    private const int FILAS_EN_PANTALLA = 500;

    /**
     * RF-INF-01…03: resumen ("Mi resumen" del líder) o un informe tabular, con los filtros. Un
     * tipo inexistente o no permitido para el rol no existe (404).
     */
    public function index(Request $request, Informes $informes, CatalogosDeFiltros $catalogos): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $filtros = FiltrosInforme::desde($request, $quien);
        $pedido = $request->query('tipo', 'resumen');

        if ($pedido === 'resumen') {
            $tipo = null;
        } else {
            $tipo = is_string($pedido) ? TipoInforme::tryFrom($pedido) : null;
            abort_if($tipo === null || ! $tipo->enPantalla() || ! $tipo->permitidoPara($quien), 404);
        }

        return Inertia::render('Informes/Index', [
            'tipo' => $tipo->value ?? 'resumen',
            'tipos' => [
                ['tipo' => 'resumen', 'etiqueta' => __('informes.resumen')],
                ...array_map(fn (TipoInforme $t): array => ['tipo' => $t->value, 'etiqueta' => $t->etiqueta()], TipoInforme::enPantallaPara($quien)),
            ],
            'filtros' => $filtros->toArray(),
            // Sin `once`: la lista de líderes no debe quedar en el navegador para otra cuenta. Al cambiar
            // de pestaña o de filtro la página pide solo lo que cambia (`only`).
            'catalogos' => fn () => $catalogos->para($quien),
            'resumen' => $tipo === null ? $informes->resumen($quien, $filtros) : null,
            'tabla' => $tipo === null ? null : $informes->tabla($tipo, $quien, $filtros)->paraPantalla(self::FILAS_EN_PANTALLA),
        ]);
    }
}
