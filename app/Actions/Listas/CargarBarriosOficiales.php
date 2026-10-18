<?php

declare(strict_types=1);

namespace App\Actions\Listas;

use App\Events\ListaAgregada;
use App\Models\Barrio;
use App\Models\Usuario;
use App\Support\Mapas;

/**
 * RF-LIS-07: agrega al catálogo de barrios los nombres del mapa del municipio: los barrios sin
 * prefijo y las veredas como "Vereda {nombre}", activos. Los que ya existen (sin distinguir
 * mayúsculas) los descarta el índice único `ux_barrios`, sin cambiarles el estado.
 */
final readonly class CargarBarriosOficiales
{
    public function __construct(private Mapas $mapas) {}

    /** @return array{creados: int, total: int} */
    public function handle(Usuario $usuario, string $departamento, string $municipio): array
    {
        $nombres = [
            ...array_column($this->mapas->zonas($departamento, $municipio, 'barrios') ?? [], 'nombre'),
            ...array_map(
                fn (string $vereda): string => "Vereda {$vereda}",
                array_column($this->mapas->zonas($departamento, $municipio, 'veredas') ?? [], 'nombre'),
            ),
        ];

        $creados = Barrio::query()->insertOrIgnore(array_map(fn (string $nombre): array => ['nombre' => $nombre], $nombres));

        ListaAgregada::dispatch($usuario, "barrios y veredas oficiales de {$departamento}/{$municipio}", $creados);

        return ['creados' => $creados, 'total' => count($nombres)];
    }
}
