<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edita una consulta, abierta o cerrada (RF-CON-03). Si ya tiene respuestas (incluidas las
 * anuladas), las listas nuevas deben contener todas las opciones anteriores, escritas igual:
 * se pueden agregar y reordenar, no quitar ni renombrar. El candidato de la campaña se cambia
 * siempre. La fila queda bloqueada mientras se revisa, para que una respuesta que llega en ese
 * instante no use una opción que se está quitando.
 */
final class ActualizarConsulta
{
    /**
     * @param  array{nombre: string, candidatos: list<string>, problemas: list<string>, candidato_propio: string|null}  $datos
     *
     * @throws ValidationException si quita o renombra opciones de una consulta con respuestas
     */
    public function handle(Usuario $por, Consulta $consulta, array $datos): void
    {
        DB::transaction(function () use ($consulta, $datos): void {
            $actual = Consulta::query()->whereKey($consulta->id)->lockForUpdate()->firstOrFail();

            if ($actual->tieneRespuestas()) {
                $errores = [];

                foreach (['candidatos', 'problemas'] as $lista) {
                    if (array_diff($actual->{$lista}, $datos[$lista]) !== []) {
                        $errores[$lista] = __('consultas.con_respuestas_opciones');
                    }
                }

                if ($errores !== []) {
                    throw ValidationException::withMessages($errores);
                }
            }

            $consulta->update($datos);
        });

        ConsultaAuditada::dispatch($por, 'consulta_editada', $consulta->nombre);
    }
}
