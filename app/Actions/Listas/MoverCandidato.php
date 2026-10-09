<?php

declare(strict_types=1);

namespace App\Actions\Listas;

use App\Models\Candidato;
use Illuminate\Support\Facades\DB;

/**
 * Sube o baja un candidato en el tarjetón intercambiando el orden con su vecino (RF-LIS-06).
 * En los extremos no hace nada. Solo el candidato movido dispara la auditoría.
 */
final class MoverCandidato
{
    /** @param  'arriba'|'abajo'  $direccion */
    public function handle(Candidato $candidato, string $direccion): void
    {
        DB::transaction(function () use ($candidato, $direccion): void {
            $todos = Candidato::query()->orderBy('orden')->orderBy('id')->lockForUpdate()->get()->values();

            // Orden consecutivo 1..n, así los que compartían número también se pueden intercambiar.
            $todos->each(function (Candidato $c, int $i): void {
                if ($c->orden !== $i + 1) {
                    $c->orden = $i + 1;
                    $c->saveQuietly();
                }
            });

            $posicion = $todos->search(fn (Candidato $c): bool => $c->is($candidato));
            $vecino = is_int($posicion) ? $todos->get($direccion === 'arriba' ? $posicion - 1 : $posicion + 1) : null;

            if (! is_int($posicion) || $vecino === null) {
                return;
            }

            $propio = $todos->get($posicion);
            [$propio->orden, $vecino->orden] = [$vecino->orden, $propio->orden];
            $vecino->saveQuietly();
            $propio->save();
        });
    }
}
