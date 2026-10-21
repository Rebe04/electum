<?php

declare(strict_types=1);

namespace App\Actions\Agenda;

use App\Events\AgendaAuditada;
use App\Models\AgendaEvento;
use App\Models\Usuario;
use App\Queries\InformeAgenda;
use App\Support\Excel\Columna;
use App\Support\Excel\Hoja;
use App\Support\Excel\LibroExcel;
use App\Support\FechaLocal;
use Carbon\CarbonImmutable;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Informe de la agenda a Excel (RF-AGE-09): Detalle, Resumen y Sin programar; se audita al terminar. */
final class ExportarAgenda
{
    public function __construct(
        private readonly LibroExcel $libro,
        private readonly InformeAgenda $informe,
    ) {}

    /** @param  array{desde: string|null, hasta: string|null}  $filtros */
    public function handle(Usuario $quien, array $filtros): StreamedResponse
    {
        $zona = FechaLocal::zona();
        $ahora = CarbonImmutable::now($zona);
        $titulo = fn (string $hoja): string => __('agenda.excel.titulo', [
            'hoja' => __("agenda.excel.hojas.{$hoja}"), 'campana' => config('app.name'), 'fecha' => $ahora->format('Y-m-d H:i'), 'codigo' => $quien->codigo,
        ]);
        $col = fn (string $clave, float $ancho, bool $numero = false): Columna => new Columna(__("agenda.excel.columnas.{$clave}"), $ancho, $numero);
        $datos = $this->informe->datos($filtros);
        $contados = 0;

        $detalle = (function () use ($filtros, $zona, &$contados): Generator {
            foreach ($this->informe->eventos($filtros)->with('responsable:id,codigo,nombre,rol')->orderBy('inicio')->orderBy('id')->lazy(200) as $e) {
                /** @var AgendaEvento $e */
                $contados++;
                $inicio = $e->inicio->setTimezone($zona);

                yield [
                    $inicio->toDateString(), $inicio->format('H:i').($e->fin === null ? '' : '–'.$e->fin->setTimezone($zona)->format('H:i')),
                    $e->tipo->etiqueta(), $e->titulo, $e->lugar,
                    $e->responsable === null ? null : "{$e->responsable->codigo} · {$e->responsable->nombre}", $e->responsable?->rol->etiqueta(),
                    implode(' · ', array_filter([$e->solicitante_nombre, $e->solicitante_organizacion, $e->solicitante_telefono])) ?: null,
                    $e->estado->etiqueta(), $e->reprogramaciones, $e->asistentes_estimados, $e->asistentes_reales,
                    $e->prioridad->etiqueta(), $e->motivo_cancelacion,
                ];
            }
        })();

        $resumen = array_map(fn (array $f): array => [
            $f['responsable'], $f['rol'], $f['eventos'], $f['realizadas'], $f['canceladas'], $f['pendientes'], $f['reprogramaciones'], $f['asistentes'], $f['ultimo'],
        ], $datos['responsables']);
        $sinProgramar = array_map(fn (array $u): array => [$u['codigo'], $u['nombre'], $u['rol']], $datos['sin_programar']);

        return $this->libro->descargar(__('agenda.excel.archivo', ['fecha' => $ahora->toDateString()]), [
            new Hoja(__('agenda.excel.hojas.detalle'), [
                $col('fecha', 12), $col('hora', 12), $col('tipo', 15), $col('titulo', 34), $col('lugar', 30), $col('responsable', 28), $col('rol', 14),
                $col('solicitante', 30), $col('estado', 14), $col('reprogramaciones', 16, true), $col('estimados', 12, true), $col('reales', 12, true),
                $col('prioridad', 10), $col('motivo', 30),
            ], $detalle, $titulo('detalle')),
            new Hoja(__('agenda.excel.hojas.resumen'), [
                $col('responsable', 28), $col('rol', 14), $col('eventos', 10, true), $col('realizadas', 11, true), $col('canceladas', 11, true),
                $col('pendientes', 11, true), $col('reprogramaciones', 16, true), $col('reales', 12, true), $col('ultimo', 13),
            ], $resumen, $titulo('resumen')),
            new Hoja(__('agenda.excel.hojas.sin_programar'), [$col('codigo', 12), $col('nombre', 30), $col('rol', 14)], $sinProgramar, $titulo('sin_programar')),
        ], function () use ($quien, $filtros, &$contados): void {
            $partes = array_filter([
                $filtros['desde'] === null ? null : "desde {$filtros['desde']}",
                $filtros['hasta'] === null ? null : "hasta {$filtros['hasta']}",
            ]);
            AgendaAuditada::dispatch($quien, 'agenda_exportada', __('agenda.auditoria.exportacion', [
                'filtros' => $partes === [] ? __('agenda.auditoria.sin_filtros') : implode(', ', $partes), 'n' => $contados,
            ]));
        });
    }
}
