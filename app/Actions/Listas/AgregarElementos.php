<?php

declare(strict_types=1);

namespace App\Actions\Listas;

use App\Events\ListaAgregada;
use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use App\Models\Usuario;

/**
 * Carga en bloque de un catálogo (RF-LIS-02). Los nombres ya llegan normalizados y sin
 * repetidos; los que ya existen (sin distinguir mayúsculas, y en el mismo municipio para los
 * puestos y los barrios) los descarta el índice único de doc 04 con ON CONFLICT DO NOTHING.
 */
final class AgregarElementos
{
    /**
     * @param  class-string<Puesto|Barrio|Responsabilidad>  $modelo
     * @param  list<string>  $nombres
     * @param  array<string, mixed>  $atributos  comunes a todas las filas (p. ej. `municipio_id`)
     * @return array{creados: int, repetidos: int}
     */
    public function handle(Usuario $usuario, string $modelo, array $nombres, array $atributos = []): array
    {
        $creados = $modelo::query()->insertOrIgnore(
            array_map(fn (string $nombre): array => ['nombre' => $nombre, ...$atributos], $nombres),
        );

        ListaAgregada::dispatch($usuario, (new $modelo)->getTable(), $creados);

        return ['creados' => $creados, 'repetidos' => count($nombres) - $creados];
    }
}
