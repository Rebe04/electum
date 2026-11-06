<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\ConsultaOpcion;
use App\Models\ConsultaPregunta;
use App\Models\ConsultaRevision;
use App\Models\Usuario;
use App\Queries\ResultadosConsulta;
use App\Queries\TrabajoDeCampo;
use App\Support\Excel\Columna;
use App\Support\Excel\Hoja;
use App\Support\Excel\LibroExcel;
use App\Support\FechaLocal;
use App\Support\FiltrosConsulta;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Consulta a Excel (RF-CON-10, RN-19): hojas Respuestas (con filtros, incluidas las anuladas, con
 * su alerta de calidad y una columna por pregunta), Resumen (sin anuladas), Avance (sin filtros) y, si
 * hay, Por revisar (RF-CON-13). Cada hoja y el nombre del
 * archivo llevan la marca "USO INTERNO — NO PUBLICAR". Las respuestas se escriben en streaming;
 * la descarga se audita al terminar con los filtros y las filas de la hoja Respuestas.
 */
final class ExportarConsulta
{
    public function __construct(
        private readonly LibroExcel $libro,
        private readonly ResultadosConsulta $resultados,
        private readonly TrabajoDeCampo $campo,
    ) {}

    public function handle(Usuario $quien, Consulta $consulta, FiltrosConsulta $filtros): StreamedResponse
    {
        $ahora = CarbonImmutable::now(FechaLocal::zona());
        $titulo = fn (string $hoja): string => (string) __('consultas.excel.titulo', [
            'hoja' => __("consultas.excel.titulos.{$hoja}"),
            'consulta' => $consulta->nombre,
            'filtros' => $filtros->describir(),
            'campana' => config('app.name'),
            'fecha' => $ahora->format('Y-m-d H:i'),
            'codigo' => $quien->codigo,
        ]);
        $col = fn (string $clave, float $ancho, bool $numero = false): Columna => new Columna((string) __("consultas.excel.columnas.{$clave}"), $ancho, $numero);
        $filas = 0;
        $consulta->loadMissing('preguntas.opciones');
        // Una sola vez para las dos hojas que las usan.
        $alertas = $this->campo->alertas($consulta);

        return $this->libro->descargar(
            (string) __('consultas.excel.archivo', ['id' => $consulta->id, 'fecha' => $ahora->toDateString()]),
            [
                new Hoja((string) __('consultas.excel.hojas.respuestas'), [
                    $col('numero', 8, true), $col('hora', 17), $col('barrio', 24), $col('encuestador', 26),
                    ...array_values($consulta->preguntas->map(fn (ConsultaPregunta $p, int $i): Columna => new Columna(($i + 1).'. '.$p->texto, 24))->all()),
                    $col('anulada', 9), $col('motivo', 28), $col('alerta', 34),
                ], $this->respuestas($consulta, $filtros, $alertas['marcas'], $filas), $titulo('respuestas')),
                new Hoja((string) __('consultas.excel.hojas.resumen'), [
                    $col('pregunta', 36), $col('opcion', 28), $col('cantidad', 10, true), $col('porcentaje', 11, true), $col('adelante', 44),
                ], $this->resumen($consulta, $filtros), $titulo('resumen')),
                new Hoja((string) __('consultas.excel.hojas.avance'), [
                    $col('tipo', 12), $col('nombre', 28), $col('barrios', 36), $col('meta', 8, true), $col('hechas', 8, true), $col('avance', 9, true), $col('alertas', 40),
                ], $this->avance($consulta, $alertas), $titulo('avance')),
                ...($consulta->revisiones()->exists() ? [new Hoja((string) __('consultas.excel.hojas.revisiones'), [
                    $col('numero', 8, true), $col('hora', 17), $col('barrio', 24), $col('encuestador', 26), $col('motivo_revision', 40), $col('estado', 12), $col('respuestas', 70),
                ], $this->revisiones($consulta), $titulo('revisiones'))] : []),
            ],
            function () use ($quien, $consulta, $filtros, &$filas): void {
                ConsultaAuditada::dispatch($quien, 'consulta_exportada', __('consultas.excel.detalle', [
                    'nombre' => $consulta->nombre, 'filtros' => $filtros->describir(), 'n' => $filas,
                ]));
            },
        );
    }

    /**
     * Las respuestas con los filtros (incluidas las anuladas), por hora e id, leídas con un cursor.
     *
     * @param  array<int, list<string>>  $marcas  motivos de alerta por id
     * @return Generator<int, array<int, string|int|null>>
     */
    private function respuestas(Consulta $consulta, FiltrosConsulta $filtros, array $marcas, int &$filas): Generator
    {
        $zona = FechaLocal::zona();
        $si = (string) __('consultas.excel.filas.si');
        $no = (string) __('consultas.excel.filas.no');
        $textos = $consulta->preguntas->flatMap(fn (ConsultaPregunta $p) => $p->opciones)->pluck('texto', 'id')->all();

        $cursor = DB::table('consulta_respuestas as r')
            ->join('barrios as b', 'b.id', '=', 'r.barrio_id')
            ->join('usuarios as u', 'u.id', '=', 'r.encuestador_id')
            ->where('r.consulta_id', $consulta->id)
            ->when($filtros->barrio, fn ($q, $barrio) => $q->where('r.barrio_id', $barrio->id))
            ->when($filtros->desde, fn ($q, string $desde) => $q->where('r.capturada_en', '>=', CarbonImmutable::parse($desde, $zona)->startOfDay()->utc()))
            ->when($filtros->hasta, fn ($q, string $hasta) => $q->where('r.capturada_en', '<', CarbonImmutable::parse($hasta, $zona)->addDay()->startOfDay()->utc()))
            ->orderBy('r.capturada_en')
            ->orderBy('r.id')
            ->selectRaw('r.id, r.capturada_en, r.anulada, r.motivo_anulacion, b.nombre as barrio, u.codigo, u.nombre')
            ->selectRaw('(select json_object_agg(v.pregunta_id, v.opcion_id) from consulta_respuesta_valores v where v.respuesta_id = r.id) as valores')
            ->cursor();

        /** @var stdClass $r */
        foreach ($cursor as $r) {
            $filas++;
            /** @var array<int, int> $valores */
            $valores = json_decode((string) $r->valores, true) ?? [];

            yield [
                (int) $r->id,
                CarbonImmutable::parse((string) $r->capturada_en)->setTimezone($zona)->format('Y-m-d H:i'),
                (string) $r->barrio,
                "{$r->codigo} · {$r->nombre}",
                ...array_values($consulta->preguntas->map(fn (ConsultaPregunta $p): ?string => $textos[$valores[$p->id] ?? 0] ?? null)->all()),
                $r->anulada ? $si : $no,
                $r->motivo_anulacion === null ? null : (string) $r->motivo_anulacion,
                isset($marcas[(int) $r->id]) ? implode('; ', $marcas[(int) $r->id]) : null,
            ];
        }
    }

    /** @return list<array<int, string|int|float|null>> */
    private function resumen(Consulta $consulta, FiltrosConsulta $filtros): array
    {
        $r = $this->resultados->calcular($consulta, $filtros);
        $f = fn (string $clave, array $datos = []): string => (string) __("consultas.excel.filas.{$clave}", $datos);
        $coma = fn (float|int|null $valor): string => number_format((float) $valor, 1, ',', '.');
        $filas = [
            [$f('validas'), null, $r['n']],
            [$f('margen'), $r['margen'] === null ? '—' : $f('margen_valor', ['margen' => $coma($r['margen'])])],
            [],
        ];
        $bloque = function (string $pregunta, array $datos) use (&$filas): void {
            foreach ($datos as $d) {
                $filas[] = [$pregunta, $d['opcion'], $d['n'], $d['pct']];
            }

            $filas[] = [];
        };

        foreach ($r['preguntas'] as $i => $pregunta) {
            $bloque(($i + 1).'. '.$pregunta['texto'], $pregunta['opciones']);
        }

        foreach ($r['pregunta_principal'] === null ? [] : $r['barrios'] as $b) {
            $filas[] = [$f('por_barrio'), $b['barrio'], $b['n'], $b['pct_lider'], $b['suficiente']
                ? $f('adelante', ['lider' => $b['lider'], 'ventaja' => $coma($b['ventaja']), 'margen' => $coma($b['margen'])])
                : $f('pocas', ['minimo' => ResultadosConsulta::MINIMO_BARRIO])];
        }

        return $filas;
    }

    /**
     * Las respuestas por revisar, en cualquier estado, con cada pregunta y opción que se pudo reconocer.
     *
     * @return list<array<int, string|int|null>>
     */
    private function revisiones(Consulta $consulta): array
    {
        $zona = FechaLocal::zona();
        $preguntas = $consulta->preguntas;

        return array_values($consulta->revisiones()->with(['barrio:id,nombre', 'encuestador:id,codigo,nombre'])
            ->orderBy('capturada_en')->orderBy('id')->get()
            ->map(fn (ConsultaRevision $r): array => [
                $r->id,
                $r->capturada_en->setTimezone($zona)->format('Y-m-d H:i'),
                $r->barrio->nombre ?? null,
                "{$r->encuestador->codigo} · {$r->encuestador->nombre}",
                $r->motivo,
                $r->estado->etiqueta(),
                implode('; ', array_map(function (string|int $clave) use ($r, $preguntas): string {
                    /** @var ConsultaPregunta|null $pregunta */
                    $pregunta = $preguntas->first(fn (ConsultaPregunta $p): bool => (string) $p->id === (string) $clave || $p->clave === $clave);
                    $valor = (string) $r->respuestas[$clave];
                    $opcion = $pregunta?->opciones->first(fn (ConsultaOpcion $o): bool => (string) $o->id === $valor);

                    return ($pregunta->texto ?? (string) $clave).': '.($opcion->texto ?? $valor);
                }, array_keys($r->respuestas))),
            ])->all());
    }

    /**
     * @param  array{marcas: array<int, list<string>>, por_encuestador: array<int, array{resumen: list<string>, ids: list<int>}>}  $alertas
     * @return list<array<int, string|int|float|null>>
     */
    private function avance(Consulta $consulta, array $alertas): array
    {
        $campo = $this->campo->avance($consulta, $alertas);
        $f = fn (string $clave): string => (string) __("consultas.excel.filas.{$clave}");

        return [
            ...array_map(fn (array $e): array => [
                $f('encuestador'), $e['encuestador'], $e['barrios'], $e['meta'], $e['total'],
                TrabajoDeCampo::pct($e['total'], $e['meta']), $e['alertas'] === [] ? null : implode('; ', $e['alertas']),
            ], $campo['encuestadores']),
            [],
            ...array_map(fn (array $b): array => [$f('barrio'), $b['nombre'], null, $b['meta'], $b['hechas'], $b['pct']], $campo['barrios']),
        ];
    }
}
