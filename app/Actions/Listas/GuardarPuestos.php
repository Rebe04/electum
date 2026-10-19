<?php

declare(strict_types=1);

namespace App\Actions\Listas;

use App\Events\PuestosImportados;
use App\Models\Puesto;
use App\Models\Usuario;
use App\Support\Importacion\RevisionPuestos;
use Illuminate\Support\Facades\DB;

/**
 * Guarda una carga de puestos revisada (RF-LIS-08) en una transacción: crea los nuevos (activos) y
 * a los existentes les cambia solo las mesas. Si otro envío creó el puesto mientras tanto, el índice
 * único `ux_puestos` lo salta sin error. Una sola entrada de auditoría (PuestosImportados).
 */
final class GuardarPuestos
{
    private const int LOTE = 500;

    /** @return array{creados: int, actualizados: int} */
    public function handle(Usuario $usuario, RevisionPuestos $revision, string $archivo): array
    {
        $resultado = DB::transaction(function () use ($revision): array {
            $creados = 0;

            foreach (array_chunk($revision->nuevos, self::LOTE) as $lote) {
                $creados += Puesto::query()->insertOrIgnore(array_map(fn (array $p): array => [
                    'nombre' => $p['nombre'],
                    'municipio_id' => $p['municipio_id'],
                    'mesas' => $p['mesas'],
                ], $lote));
            }

            $actualizados = 0;

            foreach ($revision->actualizar as $cambio) {
                $actualizados += Puesto::query()->whereKey($cambio['id'])->update(['mesas' => $cambio['despues']]);
            }

            return ['creados' => $creados, 'actualizados' => $actualizados];
        });

        PuestosImportados::dispatch($usuario, $resultado['creados'], $resultado['actualizados'], $archivo, count($revision->errores));

        return $resultado;
    }
}
