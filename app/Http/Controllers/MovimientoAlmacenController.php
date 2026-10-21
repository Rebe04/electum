<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Almacen\AnularMovimiento;
use App\Actions\Almacen\ExportarMovimientos;
use App\Enums\PersonaAlmacen;
use App\Http\Requests\Almacen\AnularMovimientoRequest;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\MovimientoLinea;
use App\Models\Usuario;
use App\Support\FechaLocal;
use App\Support\FiltrosMovimientos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MovimientoAlmacenController extends Controller
{
    private const int POR_PAGINA = 50;

    /** RF-ALM-07: movimientos, el más reciente primero, con filtros. */
    public function index(Request $request): Response
    {
        $filtros = FiltrosMovimientos::desde($request);
        $movimientos = MovimientoAlmacen::query()->filtrar($filtros)->recientes()
            ->with(['lineas.insumo:id,nombre,unidad', 'municipio', 'barrio:id,nombre', 'registradoPor:id,codigo,nombre'])
            ->paginate(self::POR_PAGINA)
            ->withQueryString()
            ->through(fn (MovimientoAlmacen $m): array => [
                'id' => $m->id,
                'tipo' => $m->tipo->value,
                'fecha' => $m->fecha->toDateString(),
                'lineas' => $m->lineas->map(fn (MovimientoLinea $l): array => [
                    'insumo' => (string) $l->insumo?->nombre, 'unidad' => (string) $l->insumo?->unidad, 'cantidad' => $l->cantidad,
                ])->all(),
                'persona' => $m->cedula === null ? null : [
                    'nombre' => (string) $m->nombre,
                    'cedula' => $m->cedula,
                    'tipo' => $m->persona_tipo?->etiqueta(),
                    'telefono' => $m->persona_tipo === PersonaAlmacen::Externa ? $m->telefono : null,
                ],
                'lugar' => implode(' · ', array_filter([$m->barrioNombre(), $m->municipio?->etiqueta])) ?: null,
                'acta' => $m->acta,
                'nota' => $m->nota,
                'registro' => $m->registradoPor === null ? null : "{$m->registradoPor->codigo} · {$m->registradoPor->nombre}",
                'anulado' => $m->anulado(),
                'motivo_anulacion' => $m->motivo_anulacion,
                'confirmado_en' => $m->confirmado_en?->setTimezone(FechaLocal::zona())->toDateString(),
            ]);

        return Inertia::render('Almacen/Movimientos', [
            'movimientos' => $movimientos,
            'filtros' => $filtros->toArray(),
            'insumos' => Insumo::query()->alfabetico()->get(['id', 'nombre']),
        ]);
    }

    /** RF-ALM-08: Excel con los filtros (admin y almacenista), auditado. */
    public function excel(Request $request, ExportarMovimientos $exportar): StreamedResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return $exportar->handle($quien, FiltrosMovimientos::desde($request));
    }

    public function anular(AnularMovimientoRequest $request, MovimientoAlmacen $movimiento, AnularMovimiento $anular): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $anular->handle($quien, $movimiento, $request->motivo());
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('almacen.anulado')]);

        return back();
    }
}
