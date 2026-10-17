<?php

declare(strict_types=1);

namespace App\Actions\Importacion;

use App\Enums\EstadoReferido;
use App\Events\ReferidosImportados;
use App\Models\Referido;
use App\Models\Usuario;
use App\Support\Importacion\FilaImportada;
use App\Support\Importacion\Revision;
use Illuminate\Support\Facades\DB;

/**
 * Guarda una importación revisada (RF-IMP-06) a nombre del líder destino, en una transacción y en
 * bloque. Si otro envío del mismo líder registró la cédula mientras tanto, el índice único parcial
 * (líder + cédula entre activos) la salta sin error. Una sola entrada de auditoría (ReferidosImportados).
 */
final class GuardarImportacion
{
    private const int LOTE = 500;

    /** @return int registros guardados */
    public function handle(Usuario $quien, Usuario $lider, Revision $revision, bool $marcarDuplicados, bool $autorizo, string $archivo): int
    {
        $ahora = now();

        $guardados = DB::transaction(function () use ($quien, $lider, $revision, $marcarDuplicados, $autorizo, $ahora): int {
            $guardados = 0;

            foreach (array_chunk($revision->aGuardar($marcarDuplicados), self::LOTE) as $lote) {
                $guardados += Referido::query()->insertOrIgnore(array_map(fn (FilaImportada $fila): array => [
                    ...$fila->datos,
                    'lider_id' => $lider->id,
                    'registrado_por' => $quien->id,
                    'autorizacion_datos' => $autorizo,
                    'estado' => EstadoReferido::Activo->value,
                    'creado_en' => $ahora,
                ], $lote));
            }

            return $guardados;
        });

        ReferidosImportados::dispatch($quien, $lider, $guardados, $archivo, count($revision->errores), count($revision->duplicados), $marcarDuplicados);

        return $guardados;
    }
}
