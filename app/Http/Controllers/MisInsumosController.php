<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Almacen\ConfirmarRecibido;
use App\Enums\TipoMovimiento;
use App\Models\MovimientoAlmacen;
use App\Models\MovimientoLinea;
use App\Models\Usuario;
use App\Queries\Tenencias;
use App\Support\FechaLocal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MisInsumosController extends Controller
{
    private const int POR_PAGINA = 50;

    /** RF-ALM-09: lo que el almacén le entregó (y lo que devolvió), con lo que tiene en su poder. */
    public function index(Request $request, Tenencias $tenencias): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return Inertia::render('MisInsumos/Index', [
            'en_su_poder' => $tenencias->deUsuario($quien->id),
            'movimientos' => $this->deUsuario($quien)->recientes()
                ->with(['lineas.insumo:id,nombre,unidad', 'registradoPor:id,codigo,nombre'])
                ->paginate(self::POR_PAGINA)
                ->through(fn (MovimientoAlmacen $m): array => [
                    'id' => $m->id,
                    'tipo' => $m->tipo->value,
                    'fecha' => $m->fecha->toDateString(),
                    'lineas' => $m->lineas->map(fn (MovimientoLinea $l): array => [
                        'insumo' => (string) $l->insumo?->nombre, 'unidad' => (string) $l->insumo?->unidad, 'cantidad' => $l->cantidad,
                    ])->all(),
                    'registro' => $m->registradoPor === null ? null : "{$m->registradoPor->codigo} · {$m->registradoPor->nombre}",
                    'anulado' => $m->anulado(),
                    'motivo_anulacion' => $m->motivo_anulacion,
                    'confirmado_en' => $m->confirmado_en?->setTimezone(FechaLocal::zona())->toDateString(),
                ]),
        ]);
    }

    /** Solo entregas suyas, vigentes y sin confirmar; cualquier otra cosa no existe para él. */
    public function confirmar(Request $request, int $movimiento, ConfirmarRecibido $confirmar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $entrega = $this->deUsuario($quien)->vigentes()->where('tipo', TipoMovimiento::Entrega->value)
            ->whereNull('confirmado_en')->findOrFail($movimiento);

        $confirmar->handle($quien, $entrega);
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('almacen.confirmado')]);

        return to_route('insumos.mios');
    }

    /** @return Builder<MovimientoAlmacen> */
    private function deUsuario(Usuario $quien): Builder
    {
        return MovimientoAlmacen::query()->where('usuario_id', $quien->id)
            ->whereIn('tipo', [TipoMovimiento::Entrega->value, TipoMovimiento::Devolucion->value]);
    }
}
