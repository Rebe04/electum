<?php

declare(strict_types=1);

namespace App\Actions\Almacen;

use App\Enums\TipoMovimiento;
use App\Events\AlmacenAuditado;
use App\Models\Insumo;
use App\Models\MovimientoAlmacen;
use App\Models\Usuario;
use App\Queries\Tenencias;
use App\Support\Almacen\PersonaEnAlmacen;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Entrada, entrega o devolución (RF-ALM-04, RF-ALM-06) en una transacción: bloquea los insumos (y
 * la cédula de la persona) para que dos movimientos a la vez nunca dejen una existencia negativa
 * ni una persona con más devuelto que recibido; cambia las existencias, guarda el movimiento con
 * sus líneas y lo audita. Los rechazos son errores de validación en la línea afectada.
 */
final class RegistrarMovimiento
{
    public function __construct(private readonly Tenencias $tenencias) {}

    /**
     * @param  array{fecha: string, acta: string|null, nota: string|null, lineas: list<array{insumo_id: int, cantidad: int}>}  $datos
     */
    public function handle(Usuario $quien, TipoMovimiento $tipo, array $datos, ?PersonaEnAlmacen $persona): MovimientoAlmacen
    {
        if (($tipo === TipoMovimiento::Entrada) !== ($persona === null)) {
            throw new LogicException('Solo las entradas van sin persona.');
        }

        return DB::transaction(function () use ($quien, $tipo, $datos, $persona): MovimientoAlmacen {
            if ($persona !== null) {
                self::bloquearCedula($persona->cedula);
            }

            $insumos = self::bloquearInsumos(array_column($datos['lineas'], 'insumo_id'));
            $tenencias = $tipo === TipoMovimiento::Devolucion && $persona !== null ? $this->tenencias->de($persona->cedula) : [];
            $errores = [];

            foreach ($datos['lineas'] as $i => $linea) {
                $insumo = $insumos[$linea['insumo_id']];
                $error = match ($tipo) {
                    TipoMovimiento::Entrada => $insumo->activo ? null : __('almacen.lineas.inactivo', ['insumo' => $insumo->nombre]),
                    TipoMovimiento::Entrega => match (true) {
                        ! $insumo->activo => __('almacen.lineas.inactivo', ['insumo' => $insumo->nombre]),
                        $linea['cantidad'] > $insumo->existencia => __('almacen.lineas.sin_existencia', ['n' => $insumo->existencia, 'unidad' => $insumo->unidad, 'insumo' => $insumo->nombre]),
                        default => null,
                    },
                    TipoMovimiento::Devolucion => $linea['cantidad'] > ($tenencias[$insumo->id] ?? 0)
                        ? __('almacen.lineas.sin_tenencia', ['nombre' => $persona?->nombre, 'n' => $tenencias[$insumo->id] ?? 0, 'unidad' => $insumo->unidad, 'insumo' => $insumo->nombre])
                        : null,
                };

                if ($error !== null) {
                    $errores["lineas.{$i}.cantidad"] = $error;
                }
            }

            if ($errores !== []) {
                throw ValidationException::withMessages($errores);
            }

            foreach ($datos['lineas'] as $linea) {
                $insumo = $insumos[$linea['insumo_id']];
                $insumo->existencia += $tipo->signo() * $linea['cantidad'];
                $insumo->save();
            }

            $movimiento = MovimientoAlmacen::query()->create([
                'tipo' => $tipo,
                'fecha' => $datos['fecha'],
                'acta' => $datos['acta'],
                'nota' => $datos['nota'],
                'registrado_por' => $quien->id,
                ...($persona?->atributos() ?? []),
            ]);
            $movimiento->lineas()->createMany($datos['lineas']);

            AlmacenAuditado::dispatch($quien, "almacen_{$tipo->value}", self::detalle($tipo, $datos, $insumos, $persona));

            return $movimiento;
        });
    }

    /**
     * Los insumos de las líneas, bloqueados en orden de id (dos transacciones nunca se esperan en
     * cruz).
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Insumo>
     */
    public static function bloquearInsumos(array $ids): Collection
    {
        return Insumo::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /** Un movimiento de esta cédula a la vez: lo que tiene la persona no cambia mientras se revisa. */
    public static function bloquearCedula(string $cedula): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["almacen:{$cedula}"]);
    }

    /**
     * @param  array{fecha: string, acta: string|null, nota: string|null, lineas: list<array{insumo_id: int, cantidad: int}>}  $datos
     * @param  Collection<int, Insumo>  $insumos
     */
    private static function detalle(TipoMovimiento $tipo, array $datos, Collection $insumos, ?PersonaEnAlmacen $persona): string
    {
        $lineas = implode(', ', array_map(
            fn (array $l): string => __('almacen.auditoria.linea', ['cantidad' => $l['cantidad'], 'insumo' => $insumos[$l['insumo_id']]->nombre]),
            $datos['lineas'],
        ));

        if ($persona !== null) {
            return __('almacen.auditoria.persona', ['nombre' => $persona->nombre, 'cedula' => $persona->cedula, 'lineas' => $lineas]);
        }

        return __('almacen.auditoria.entrada', ['n' => count($datos['lineas']), 'lineas' => $lineas])
            .($datos['acta'] === null ? '' : __('almacen.auditoria.acta', ['acta' => $datos['acta']]));
    }
}
