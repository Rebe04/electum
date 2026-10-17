<?php

declare(strict_types=1);

namespace App\Support\Importacion;

/**
 * Resultado de revisar un archivo (RF-IMP-04): filas nuevas, duplicadas (las tiene otro líder), ya
 * registradas (las tiene el líder destino) y con error, en el orden del archivo.
 */
final readonly class Revision
{
    public const int MAXIMO_ERRORES = 300;

    public const int MAXIMO_LISTA = 100;

    public const int MUESTRA = 8;

    /**
     * @param  list<FilaImportada>  $nuevos
     * @param  list<FilaImportada>  $duplicados
     * @param  list<FilaImportada>  $yaRegistrados
     * @param  list<array{fila: int, cedula: string, nombre: string, mensaje: string}>  $errores
     */
    public function __construct(
        public int $total,
        public array $nuevos,
        public array $duplicados,
        public array $yaRegistrados,
        public array $errores,
    ) {}

    /**
     * Lo que se guardaría: los nuevos y, si se marcan, también los duplicados, en el orden del archivo.
     *
     * @return list<FilaImportada>
     */
    public function aGuardar(bool $marcarDuplicados): array
    {
        $filas = $marcarDuplicados ? [...$this->nuevos, ...$this->duplicados] : $this->nuevos;
        usort($filas, fn (FilaImportada $a, FilaImportada $b): int => $a->fila <=> $b->fila);

        return $filas;
    }

    /**
     * Vista previa (RF-IMP-06): cifras, errores (hasta 300), muestra de 8 nuevos y listas de
     * duplicados y ya registrados (hasta 100 cada una).
     *
     * @return array<string, mixed>
     */
    public function paraPantalla(bool $marcarDuplicados): array
    {
        $resumen = fn (array $filas): array => array_map(fn (FilaImportada $f): array => $f->resumen(), $filas);

        return [
            'total' => $this->total,
            'nuevos' => count($this->nuevos),
            'duplicados' => count($this->duplicados),
            'ya_registrados' => count($this->yaRegistrados),
            'errores' => array_slice($this->errores, 0, self::MAXIMO_ERRORES),
            'total_errores' => count($this->errores),
            'a_guardar' => count($this->aGuardar($marcarDuplicados)),
            'muestra' => $resumen(array_slice($this->nuevos, 0, self::MUESTRA)),
            'lista_duplicados' => $resumen(array_slice($this->duplicados, 0, self::MAXIMO_LISTA)),
            'lista_ya_registrados' => $resumen(array_slice($this->yaRegistrados, 0, self::MAXIMO_LISTA)),
        ];
    }
}
