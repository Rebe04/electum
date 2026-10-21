<?php

declare(strict_types=1);

namespace App\Actions\Almacen;

use App\Enums\PersonaAlmacen;
use App\Events\AlmacenAuditado;
use App\Models\MovimientoAlmacen;
use App\Models\Usuario;
use App\Queries\Existencias;
use App\Support\Excel\Columna;
use App\Support\Excel\Hoja;
use App\Support\Excel\LibroExcel;
use App\Support\FechaLocal;
use App\Support\FiltrosMovimientos;
use Carbon\CarbonImmutable;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Movimientos a Excel (RF-ALM-08): hoja "Movimientos" (una fila por línea, con los filtros e
 * incluidos los anulados) y hoja "Existencias". La descarga se audita al terminar.
 */
final class ExportarMovimientos
{
    public function __construct(
        private readonly LibroExcel $libro,
        private readonly Existencias $existencias,
    ) {}

    public function handle(Usuario $quien, FiltrosMovimientos $filtros): StreamedResponse
    {
        $ahora = CarbonImmutable::now(FechaLocal::zona());
        $titulo = fn (string $hoja): string => __('almacen.excel.titulo', [
            'hoja' => __("almacen.excel.hojas.{$hoja}"), 'campana' => config('app.name'), 'fecha' => $ahora->format('Y-m-d H:i'), 'codigo' => $quien->codigo,
        ]);
        $col = fn (string $clave, float $ancho, bool $numero = false): Columna => new Columna(__("almacen.excel.columnas.{$clave}"), $ancho, $numero);
        $contadas = 0;

        $movimientos = (function () use ($filtros, &$contadas): Generator {
            $consulta = MovimientoAlmacen::query()->filtrar($filtros)->recientes()
                ->with(['lineas.insumo:id,nombre,unidad', 'municipio', 'barrio:id,nombre', 'registradoPor:id,codigo,nombre']);

            foreach ($consulta->lazy(200) as $m) {
                foreach ($m->lineas as $linea) {
                    $contadas++;

                    yield [
                        $m->fecha->toDateString(), $m->tipo->etiqueta(), $linea->insumo?->nombre, $linea->cantidad, $linea->insumo?->unidad,
                        $m->nombre, $m->cedula, $m->persona_tipo?->etiqueta(),
                        $m->persona_tipo === PersonaAlmacen::Externa ? $m->telefono : null,
                        $m->municipio?->etiqueta, $m->barrioNombre(), $m->acta, $m->nota,
                        $m->registradoPor === null ? null : "{$m->registradoPor->codigo} · {$m->registradoPor->nombre}",
                        __($m->anulado() ? 'almacen.excel.si' : 'almacen.excel.no'), $m->motivo_anulacion,
                        $m->confirmado_en?->setTimezone(FechaLocal::zona())->format('Y-m-d H:i'),
                    ];
                }
            }
        })();

        $existencias = array_map(fn (array $f): array => [
            $f['nombre'], $f['unidad'], $f['existencia'], $f['minimo_alerta'], $f['entregadas'],
            __('almacen.excel.estados.'.($f['activo'] ? $f['estado'] : 'inactivo')),
        ], $this->existencias->filas(todos: true));

        return $this->libro->descargar(__('almacen.excel.archivo', ['fecha' => $ahora->toDateString()]), [
            new Hoja(__('almacen.excel.hojas.movimientos'), [
                $col('fecha', 12), $col('tipo', 12), $col('insumo', 24), $col('cantidad', 10, true), $col('unidad', 12),
                $col('persona', 28), $col('cedula', 14), $col('persona_tipo', 16), $col('telefono', 14),
                $col('municipio', 22), $col('barrio', 22), $col('acta', 12), $col('nota', 30),
                $col('registro', 26), $col('anulado', 10), $col('motivo', 30), $col('recibido', 17),
            ], $movimientos, $titulo('movimientos')),
            new Hoja(__('almacen.excel.hojas.existencias'), [
                $col('insumo', 24), $col('unidad', 12), $col('existencia', 12, true), $col('minimo', 10, true), $col('entregadas', 12, true), $col('estado', 14),
            ], $existencias, $titulo('existencias')),
        ], function () use ($quien, $filtros, &$contadas): void {
            AlmacenAuditado::dispatch($quien, 'almacen_exportado', __('almacen.auditoria.exportacion', ['filtros' => $filtros->describir(), 'n' => $contadas]));
        });
    }
}
