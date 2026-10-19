<?php

declare(strict_types=1);

namespace App\Actions\DiaE;

use App\Events\ExportacionGenerada;
use App\Models\Candidato;
use App\Models\Usuario;
use App\Queries\TableroDiaE;
use App\Support\Excel\Columna;
use App\Support\Excel\Hoja;
use App\Support\Excel\LibroExcel;
use App\Support\FechaLocal;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Día E a Excel (RF-DIA-09): Consolidado, Mesas (todos los reportes visibles, en el orden del
 * tablero, con una columna por candidato) y Avance por puesto. Se audita al terminar la descarga.
 */
final class ExportarDiaE
{
    public function __construct(
        private readonly LibroExcel $libro,
        private readonly TableroDiaE $tablero,
    ) {}

    public function handle(Usuario $quien): StreamedResponse
    {
        $ahora = CarbonImmutable::now(FechaLocal::zona());
        $fecha = $ahora->format('Y-m-d H:i');
        $t = $this->tablero->calcular($quien, limite: null);
        $col = fn (string $clave, float $ancho, bool $numero = false) => new Columna((string) __("dia.columnas.{$clave}"), $ancho, $numero);
        $fila = fn (string $clave): string => (string) __("dia.filas.{$clave}");
        $candidatos = $this->candidatosDeLasMesas($t['reportes']);

        $consolidado = [
            ...array_map(fn (array $c): array => [$c['nombre'], $c['votos'], $c['porcentaje']], $t['consolidado']),
            [$fila('blanco'), $t['blanco']],
            [$fila('nulos'), $t['nulos']],
            [$fila('no_marcados'), $t['no_marcados']],
            [$fila('urna'), $t['votos_urna']],
        ];

        $mesas = array_map(function (array $r) use ($candidatos, $fila): array {
            $votos = array_column($r['votos'], 'votos', 'candidato_id');

            return [
                $r['municipio'], $r['puesto'], $r['mesa'], $r['testigo'], $r['telefono'],
                CarbonImmutable::parse($r['hora'])->setTimezone(FechaLocal::zona())->format('Y-m-d H:i'),
                $r['sufragantes'], $r['votos_urna'],
                ...array_map(fn (Candidato $c): ?int => $votos[$c->id] ?? null, $candidatos),
                $r['blanco'], $r['nulos'], $r['no_marcados'],
                $fila($r['principal'] ? 'si' : 'no'),
                $r['alertas'] === [] ? null : implode(' ', $r['alertas']),
                $r['observaciones'],
            ];
        }, $t['reportes']);

        $avance = array_map(fn (array $p): array => [
            $p['municipio'], $p['puesto'], $p['mesas'], $p['reportadas'],
            match (true) {
                $p['pendientes'] === null => $fila('sin_mesas'),
                $p['pendientes'] === [] => $fila('sin_pendientes'),
                default => implode(', ', $p['pendientes']),
            },
        ], $t['avance']);

        $total = count($t['reportes']);

        return $this->libro->descargar("dia-e-{$ahora->toDateString()}.xlsx", [
            new Hoja((string) __('dia.hojas.consolidado'), [
                $col('candidato', 32), $col('votos', 12, true), $col('porcentaje', 18, true),
            ], $consolidado, (string) __('dia.titulos.consolidado', [
                'reportadas' => $t['mesas_reportadas'], 'total' => $t['mesas_total'] > 0 ? $t['mesas_total'] : '?', 'fecha' => $fecha,
            ])),
            new Hoja((string) __('dia.hojas.mesas'), [
                $col('municipio', 22), $col('puesto', 30), $col('mesa', 8, true), $col('testigo', 28), $col('telefono', 14),
                $col('hora', 17), $col('sufragantes', 14, true), $col('votos_urna', 14, true),
                ...array_map(fn (Candidato $c): Columna => new Columna($c->nombre, 14, true), $candidatos),
                $col('blanco', 10, true), $col('nulos', 10, true), $col('no_marcados', 12, true),
                $col('principal', 30), $col('alertas', 50), $col('observaciones', 40),
            ], $mesas, (string) __('dia.titulos.mesas', ['fecha' => $fecha])),
            new Hoja((string) __('dia.hojas.avance'), [
                $col('municipio', 22), $col('puesto', 30), $col('mesas', 10, true), $col('reportadas', 12, true), $col('pendientes', 40),
            ], $avance, (string) __('dia.titulos.avance', ['fecha' => $fecha])),
        ], function () use ($quien, $total): void {
            ExportacionGenerada::dispatch($quien, (string) __('dia.exportacion', ['n' => $total]));
        });
    }

    /**
     * Columnas de candidatos de la hoja Mesas: los activos y los que tengan votos en algún reporte,
     * en el orden del tarjetón.
     *
     * @param  list<array<string, mixed>>  $reportes
     * @return list<Candidato>
     */
    private function candidatosDeLasMesas(array $reportes): array
    {
        $conVotos = [];

        foreach ($reportes as $r) {
            foreach ($r['votos'] as $v) {
                if ($v['votos'] > 0) {
                    $conVotos[$v['candidato_id']] = true;
                }
            }
        }

        $columnas = [];

        foreach (Candidato::query()->orderBy('orden')->orderBy('id')->get(['id', 'nombre', 'activo']) as $c) {
            if ($c->activo || isset($conVotos[$c->id])) {
                $columnas[] = $c;
            }
        }

        return $columnas;
    }
}
