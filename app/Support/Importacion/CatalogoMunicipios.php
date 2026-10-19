<?php

declare(strict_types=1);

namespace App\Support\Importacion;

use App\Models\Municipio;
use App\Support\MunicipioPredeterminado;
use App\Support\Normalizador;

/**
 * Municipios de la tabla por nombre normalizado, y por los nombres alternos conocidos, para las
 * importaciones (RF-IMP-04, RF-LIS-08). Se crea uno por archivo: carga todos los municipios una vez.
 */
final class CatalogoMunicipios
{
    /**
     * Otros nombres con que los archivos (p. ej. de la Registraduría) llaman a un municipio de la
     * tabla: nombre normalizado => [departamento, nombre en la tabla].
     */
    private const array ALTERNOS = [
        'san martin de los llanos' => ['Meta', 'San Martín'],
        'uribe' => ['Meta', 'La Uribe'],
    ];

    /** @var array<string, list<array{id: int, nombre: string, departamento: string, etiqueta: string}>> */
    private array $porNombre = [];

    public function __construct()
    {
        foreach (Municipio::query()->get(['id', 'departamento', 'nombre']) as $municipio) {
            $this->porNombre[Normalizador::encabezado($municipio->nombre)][] = [
                'id' => $municipio->id,
                'nombre' => $municipio->nombre,
                'departamento' => Normalizador::encabezado($municipio->departamento),
                'etiqueta' => $municipio->etiqueta,
            ];
        }

        foreach (self::ALTERNOS as $alterno => [$departamento, $nombre]) {
            $destino = Normalizador::encabezado($departamento);

            foreach ($this->porNombre[Normalizador::encabezado($nombre)] ?? [] as $municipio) {
                if ($municipio['departamento'] === $destino) {
                    $this->porNombre[$alterno][] = $municipio;
                }
            }
        }
    }

    /**
     * Por nombre normalizado; con departamento si viene; entre homónimos sin departamento, el
     * predeterminado (RN-13); si no está entre ellos, se pide el departamento. Si no, el mensaje.
     *
     * @return array{id: int, nombre: string, departamento: string, etiqueta: string}|string
     */
    public function buscar(string $nombre, string $departamento): array|string
    {
        $candidatos = $this->porNombre[Normalizador::encabezado($nombre)] ?? [];

        if ($departamento !== '') {
            $deptoNormalizado = Normalizador::encabezado($departamento);
            $candidatos = array_values(array_filter($candidatos, fn (array $m): bool => $m['departamento'] === $deptoNormalizado));

            return $candidatos[0] ?? __('importacion.fila.municipio_no_existe_en', ['municipio' => $nombre, 'departamento' => $departamento]);
        }

        if ($candidatos === []) {
            return __('importacion.fila.municipio_no_existe', ['municipio' => $nombre]);
        }

        if (count($candidatos) === 1) {
            return $candidatos[0];
        }

        $predeterminado = MunicipioPredeterminado::id();

        foreach ($candidatos as $candidato) {
            if ($candidato['id'] === $predeterminado) {
                return $candidato;
            }
        }

        return __('importacion.fila.municipio_homonimos', ['municipio' => $nombre]);
    }
}
