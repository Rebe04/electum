<?php

declare(strict_types=1);

namespace App\Support\Migracion;

/**
 * Resultado de `legado:importar` (RF-SIS-09): conteos y cifras del sistema anterior junto a los de
 * aquí, y avisos de lo que se ajustó. Los avisos por fila se agrupan por tipo con hasta 10 IDs.
 */
final class InformeMigracion
{
    private const int IDS_POR_AVISO = 10;

    /** @var array<string, array{0: int, 1: int}> */
    public array $conteos = [];

    /** @var array<string, array{0: int, 1: int}> */
    public array $cifras = [];

    /** @var list<string> */
    public array $avisos = [];

    /** @var array<string, array{total: int, ids: list<int|string>}> */
    private array $porFila = [];

    public int $fotos = 0;

    public int $fotosCopiadas = 0;

    public function __construct(public readonly bool $simulacion) {}

    /** @param  array<string, string|int>  $reemplazos */
    public function avisar(string $clave, array $reemplazos = []): void
    {
        $this->avisos[] = __('legado.aviso.'.$clave, $reemplazos);
    }

    /** Aviso que se repite por fila: se cuenta una vez por tipo. */
    public function avisarFila(string $mensaje, int|string $id): void
    {
        $this->porFila[$mensaje] ??= ['total' => 0, 'ids' => []];
        $this->porFila[$mensaje]['total']++;

        if (count($this->porFila[$mensaje]['ids']) < self::IDS_POR_AVISO) {
            $this->porFila[$mensaje]['ids'][] = $id;
        }
    }

    /** @return list<string> */
    public function todosLosAvisos(): array
    {
        $filas = [];

        foreach ($this->porFila as $mensaje => $grupo) {
            $ids = implode(', ', $grupo['ids']).($grupo['total'] > count($grupo['ids']) ? '…' : '');
            $filas[] = $mensaje.' — '.__('legado.aviso.filas', ['cuantas' => $grupo['total'], 'ids' => $ids]);
        }

        return [...$this->avisos, ...$filas];
    }

    public function cifrasCoinciden(): bool
    {
        foreach ($this->cifras as [$antes, $despues]) {
            if ($antes !== $despues) {
                return false;
            }
        }

        return true;
    }

    /** Detalle de la auditoría `migracion_legado`. */
    public function detalle(): string
    {
        $conteos = [];

        foreach ($this->conteos as $tabla => [, $aqui]) {
            $conteos[] = $aqui.' '.$tabla;
        }

        return __('legado.informe.detalle', ['conteos' => implode(', ', $conteos)]);
    }
}
