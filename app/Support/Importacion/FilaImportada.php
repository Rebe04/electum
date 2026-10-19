<?php

declare(strict_types=1);

namespace App\Support\Importacion;

/** Fila válida del archivo, lista para guardar (RF-IMP-04). */
final readonly class FilaImportada
{
    /**
     * @param  array{nombre_completo: string, cedula: string, telefono: string, municipio_id: int, puesto_id: int|null, puesto_texto: string|null, mesa: string|null, barrio_id: int|null, barrio_texto: string|null}  $datos
     */
    public function __construct(
        public int $fila,
        public array $datos,
        public string $municipio,
        public string $puesto,
        public string $barrio,
    ) {}

    /** @return array{fila: int, nombre: string, cedula: string, telefono: string, municipio: string, puesto: string, mesa: string|null, barrio: string} */
    public function resumen(): array
    {
        return [
            'fila' => $this->fila,
            'nombre' => $this->datos['nombre_completo'],
            'cedula' => $this->datos['cedula'],
            'telefono' => $this->datos['telefono'],
            'municipio' => $this->municipio,
            'puesto' => $this->puesto,
            'mesa' => $this->datos['mesa'],
            'barrio' => $this->barrio,
        ];
    }
}
