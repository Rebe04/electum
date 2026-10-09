<?php

declare(strict_types=1);

namespace App\Actions\Listas;

use App\Events\CandidatosAgregados;
use App\Models\Candidato;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Carga en bloque de candidatos (RF-LIS-06): los nuevos van al final del tarjetón con orden
 * consecutivo; los que ya existen (sin distinguir mayúsculas) se ignoran.
 */
final class AgregarCandidatos
{
    /**
     * @param  list<string>  $nombres  normalizados y sin repetidos
     * @return array{creados: int, repetidos: int}
     */
    public function handle(Usuario $usuario, array $nombres): array
    {
        $creados = DB::transaction(function () use ($nombres): int {
            $existentes = Candidato::query()
                ->whereIn(DB::raw('lower(nombre)'), array_map(mb_strtolower(...), $nombres))
                ->lockForUpdate()
                ->pluck('nombre')
                ->map(fn (string $nombre): string => mb_strtolower($nombre))
                ->all();

            $nuevos = array_values(array_filter($nombres, fn (string $nombre): bool => ! in_array(mb_strtolower($nombre), $existentes, true)));
            $siguiente = (int) Candidato::query()->max('orden') + 1;

            // ON CONFLICT DO NOTHING (índice ux_candidatos) cubre una carga simultánea con el mismo nombre.
            return Candidato::query()->insertOrIgnore(array_map(
                fn (string $nombre, int $i): array => ['nombre' => $nombre, 'orden' => $siguiente + $i],
                $nuevos,
                array_keys($nuevos),
            ));
        });

        CandidatosAgregados::dispatch($usuario, $creados);

        return ['creados' => $creados, 'repetidos' => count($nombres) - $creados];
    }
}
