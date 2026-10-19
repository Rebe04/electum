<?php

declare(strict_types=1);

namespace App\Support\Importacion;

/**
 * Resultado de revisar un archivo de puestos (RF-LIS-08): puestos nuevos, existentes cuyas mesas
 * cambian, existentes sin cambios y filas con error, en el orden del archivo.
 *
 * @phpstan-type Nuevo array{fila: int, municipio_id: int, municipio: string, nombre: string, mesas: int|null}
 * @phpstan-type Cambio array{fila: int, id: int, municipio: string, nombre: string, antes: int|null, despues: int}
 * @phpstan-type ErrorPuesto array{fila: int, municipio: string, puesto: string, mensaje: string}
 */
final readonly class RevisionPuestos
{
    public const int MAXIMO_ERRORES = 300;

    public const int MAXIMO_LISTA = 100;

    /**
     * @param  list<Nuevo>  $nuevos
     * @param  list<Cambio>  $actualizar
     * @param  list<ErrorPuesto>  $errores
     */
    public function __construct(
        public int $total,
        public array $nuevos,
        public array $actualizar,
        public int $sinCambios,
        public array $errores,
    ) {}

    public function aGuardar(): int
    {
        return count($this->nuevos) + count($this->actualizar);
    }

    /**
     * Vista previa: cifras, errores (hasta 300) y listas de nuevos y de cambios (hasta 100 cada una).
     *
     * @return array<string, mixed>
     */
    public function paraPantalla(): array
    {
        return [
            'total' => $this->total,
            'nuevos' => count($this->nuevos),
            'actualizar' => count($this->actualizar),
            'sin_cambios' => $this->sinCambios,
            'errores' => array_slice($this->errores, 0, self::MAXIMO_ERRORES),
            'total_errores' => count($this->errores),
            'a_guardar' => $this->aGuardar(),
            'lista_nuevos' => array_map(fn (array $p): array => [
                'fila' => $p['fila'], 'puesto' => $p['nombre'], 'municipio' => $p['municipio'], 'mesas' => $p['mesas'],
            ], array_slice($this->nuevos, 0, self::MAXIMO_LISTA)),
            'lista_actualizar' => array_map(fn (array $p): array => [
                'fila' => $p['fila'], 'puesto' => $p['nombre'], 'municipio' => $p['municipio'], 'antes' => $p['antes'], 'despues' => $p['despues'],
            ], array_slice($this->actualizar, 0, self::MAXIMO_LISTA)),
        ];
    }
}
