<?php

declare(strict_types=1);

namespace App\Actions\Importacion;

use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Support\Colacion;
use App\Support\Excel\Columna;
use App\Support\Excel\Hoja;
use App\Support\Excel\LibroExcel;
use App\Support\MunicipioPredeterminado;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plantilla de importación (RF-IMP-01): hojas Referidos (solo el encabezado), Instrucciones, Puestos
 * activos y Barrios activos (con su municipio), sin título (el encabezado va en la fila 1).
 */
final class PlantillaReferidos
{
    public const string ARCHIVO = 'plantilla-referidos.xlsx';

    public function __construct(private readonly LibroExcel $libro) {}

    public function handle(): StreamedResponse
    {
        $hoja = fn (string $clave) => __("importacion.plantilla.hojas.{$clave}");
        $campo = fn (string $clave, float $ancho, bool $numero = false) => new Columna(__("importacion.campos.{$clave}"), $ancho, $numero);
        $predeterminado = Municipio::query()->findOrFail(MunicipioPredeterminado::id());

        /** @var list<string> $instrucciones */
        $instrucciones = __('importacion.plantilla.instrucciones', [
            'municipio' => $predeterminado->nombre,
            'departamento' => $predeterminado->departamento,
        ]);

        $puestos = Puesto::query()->activos()
            ->join('municipios', 'municipios.id', '=', 'puestos.municipio_id')
            ->orderByRaw(Colacion::es('municipios.nombre'))->orderByRaw(Colacion::es('puestos.nombre'))
            ->toBase()
            ->select(['puestos.nombre', 'municipios.nombre as municipio_nombre', 'municipios.departamento', 'puestos.mesas'])
            ->cursor()
            ->map(fn (stdClass $p): array => [(string) $p->nombre, (string) $p->municipio_nombre, (string) $p->departamento, $p->mesas === null ? null : (int) $p->mesas]);

        $barrios = Barrio::query()->activos()
            ->join('municipios', 'municipios.id', '=', 'barrios.municipio_id')
            ->orderByRaw(Colacion::es('municipios.nombre'))->orderByRaw(Colacion::es('barrios.nombre'))
            ->toBase()
            ->select(['barrios.nombre', 'municipios.nombre as municipio_nombre', 'municipios.departamento'])
            ->cursor()
            ->map(fn (stdClass $b): array => [(string) $b->nombre, (string) $b->municipio_nombre, (string) $b->departamento]);

        return $this->libro->descargar(self::ARCHIVO, [
            new Hoja($hoja('referidos'), [
                $campo('nombre', 32), $campo('cedula', 14), $campo('telefono', 14), $campo('departamento', 18),
                $campo('municipio', 22), $campo('puesto', 30), $campo('mesa', 8), $campo('barrio', 24),
            ], []),
            new Hoja($hoja('instrucciones'), [
                new Columna(__('importacion.plantilla.columnas.numero'), 5, true),
                new Columna(__('importacion.plantilla.columnas.instruccion'), 120),
            ], array_map(fn (int $i, string $texto): array => [$i + 1, $texto], array_keys($instrucciones), $instrucciones)),
            new Hoja($hoja('puestos'), [
                $campo('puesto', 34), new Columna(__('importacion.campos.municipio'), 22), $campo('departamento', 18),
                new Columna(__('importacion.plantilla.columnas.mesas'), 8, true),
            ], $puestos),
            new Hoja($hoja('barrios'), [
                $campo('barrio', 34), new Columna(__('importacion.campos.municipio'), 22), $campo('departamento', 18),
            ], $barrios),
        ]);
    }
}
