<?php

declare(strict_types=1);

namespace App\Actions\Listas;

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
 * Plantilla de la carga de puestos (RF-LIS-08): hoja Puestos con los puestos activos ya cargados
 * (para corregir mesas y volver a subirla) e Instrucciones, sin título (encabezado en la fila 1).
 */
final readonly class PlantillaPuestos
{
    public function __construct(private LibroExcel $libro) {}

    public function handle(): StreamedResponse
    {
        $campo = fn (string $clave, float $ancho, bool $numero = false) => new Columna(__("importacion.campos.{$clave}"), $ancho, $numero);
        $predeterminado = Municipio::query()->findOrFail(MunicipioPredeterminado::id());

        /** @var list<string> $instrucciones */
        $instrucciones = __('listas.importar.plantilla.instrucciones', [
            'municipio' => $predeterminado->nombre,
            'departamento' => $predeterminado->departamento,
        ]);

        $puestos = Puesto::query()->activos()
            ->join('municipios', 'municipios.id', '=', 'puestos.municipio_id')
            ->orderByRaw(Colacion::es('municipios.nombre'))->orderByRaw(Colacion::es('puestos.nombre'))
            ->toBase()
            ->select(['municipios.departamento', 'municipios.nombre as municipio_nombre', 'puestos.nombre', 'puestos.mesas'])
            ->cursor()
            ->map(fn (stdClass $p): array => [(string) $p->departamento, (string) $p->municipio_nombre, (string) $p->nombre, $p->mesas === null ? null : (int) $p->mesas]);

        return $this->libro->descargar(__('listas.importar.plantilla.archivo'), [
            new Hoja(__('listas.importar.plantilla.hojas.puestos'), [
                $campo('departamento', 18), $campo('municipio', 22), $campo('puesto', 40), $campo('mesas', 16, true),
            ], $puestos),
            new Hoja(__('listas.importar.plantilla.hojas.instrucciones'), [
                new Columna(__('importacion.plantilla.columnas.numero'), 5, true),
                new Columna(__('importacion.plantilla.columnas.instruccion'), 110),
            ], array_map(fn (int $i, string $texto): array => [$i + 1, $texto], array_keys($instrucciones), $instrucciones)),
        ]);
    }
}
