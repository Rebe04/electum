<?php

declare(strict_types=1);

namespace App\Actions\Testigos;

use App\Events\ExportacionGenerada;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Queries\CoberturaMesas;
use App\Support\Excel\Columna;
use App\Support\Excel\Hoja;
use App\Support\Excel\LibroExcel;
use App\Support\FechaLocal;
use App\Support\MesasParser;
use Carbon\CarbonImmutable;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Testigos a Excel (RF-TES-09): hoja "Testigos" con el alcance (RN-04) y hoja "Cobertura de mesas"
 * (sin alcance). Se audita al terminar la descarga.
 */
final class ExportarTestigos
{
    public function __construct(
        private readonly LibroExcel $libro,
        private readonly CoberturaMesas $cobertura,
    ) {}

    public function handle(Usuario $quien): StreamedResponse
    {
        $ahora = CarbonImmutable::now(FechaLocal::zona());
        $titulo = fn (string $hoja) => __("testigos.titulos.{$hoja}", ['campana' => config('app.name'), 'fecha' => $ahora->format('Y-m-d H:i'), 'codigo' => $quien->codigo]);
        $col = fn (string $clave, float $ancho, bool $numero = false) => new Columna(__("testigos.columnas.{$clave}"), $ancho, $numero);

        $contados = 0;
        $testigos = (function () use ($quien, &$contados): Generator {
            $consulta = Testigo::query()->visiblePara($quien)
                ->with(['puesto.municipio', 'responsabilidad:id,nombre', 'registradoPor:id,codigo,nombre'])
                ->orderBy('nombre_completo')->orderBy('id');

            foreach ($consulta->lazy(200) as $t) {
                $contados++;

                yield [
                    $t->nombre_completo, $t->cedula, $t->telefono, $t->correo, $t->puesto?->municipio?->etiqueta, $t->puesto?->nombre,
                    MesasParser::escribir($t->mesas ?? []), $t->responsabilidad?->nombre, $t->observaciones,
                    $t->registradoPor === null ? null : "{$t->registradoPor->codigo} - {$t->registradoPor->nombre}",
                    __($t->activo ? 'testigos.activo' : 'testigos.retirado_estado'),
                ];
            }
        })();

        $cobertura = array_map(fn (array $p): array => [
            $p['municipio'], $p['puesto'], $p['mesas'], $p['testigos'], $p['cubiertas'], $p['sin_testigo'], $p['cobertura'], $p['lista_sin_testigo'], $p['repetidas'],
        ], $this->cobertura->calcular()['puestos']);

        return $this->libro->descargar("testigos-{$ahora->toDateString()}.xlsx", [
            new Hoja(__('testigos.hojas.testigos'), [
                $col('nombre_completo', 30), $col('cedula', 14), $col('telefono', 14), $col('correo', 24), $col('municipio', 22),
                $col('puesto', 30), $col('mesas', 14), $col('responsabilidad', 26), $col('observaciones', 30), $col('registrado_por', 28), $col('estado', 10),
            ], $testigos, $titulo('testigos')),
            new Hoja(__('testigos.hojas.cobertura'), [
                $col('municipio', 22), $col('puesto', 30), $col('mesas_puesto', 12, true), $col('testigos', 10, true), $col('cubiertas', 12, true),
                $col('sin_testigo', 12, true), $col('cobertura', 11, true), $col('lista_sin_testigo', 28), $col('repetidas', 26),
            ], $cobertura, $titulo('cobertura')),
        ], function () use ($quien, &$contados): void {
            // Las filas de testigos (la cobertura es de todos los puestos activos).
            ExportacionGenerada::dispatch($quien, __('testigos.exportacion', ['n' => $contados]));
        });
    }
}
