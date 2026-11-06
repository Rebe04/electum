<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Events\ConsultaAuditada;
use App\Models\Consulta;
use App\Models\ConsultaOpcion;
use App\Models\ConsultaPregunta;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edita una consulta, abierta o cerrada (RF-CON-03). Si ya tiene respuestas (incluidas las anuladas y
 * las por revisar), se pueden agregar opciones y reordenar, pero no quitar ni renombrar opciones, ni
 * agregar, quitar o cambiar el texto de las preguntas. La pregunta principal y la opción de la campaña se
 * cambian siempre. La fila queda bloqueada mientras se revisa, para que una respuesta que llega en ese
 * instante no use una opción que se está quitando.
 */
final class ActualizarConsulta
{
    public function __construct(private readonly GuardarPreguntas $preguntas) {}

    /**
     * @param  array{nombre: string, preguntas: list<array{id: int|null, texto: string, opciones: list<string>, principal: bool}>, opcion_campana: string|null}  $datos
     *
     * @throws ValidationException si cambia lo que ya tiene respuestas
     */
    public function handle(Usuario $por, Consulta $consulta, array $datos): void
    {
        DB::transaction(function () use ($consulta, $datos): void {
            $actual = Consulta::query()->whereKey($consulta->id)->lockForUpdate()->firstOrFail();

            if ($actual->tieneRespuestas() && ! $this->conservaLoRespondido($actual, $datos['preguntas'])) {
                throw ValidationException::withMessages(['preguntas' => __('consultas.con_respuestas_opciones')]);
            }

            $consulta->update(['nombre' => $datos['nombre']]);
            $this->preguntas->handle($consulta, $datos['preguntas'], $datos['opcion_campana']);
        });

        ConsultaAuditada::dispatch($por, 'consulta_editada', $consulta->nombre);
    }

    /** @param  list<array{id: int|null, texto: string, opciones: list<string>, principal: bool}>  $preguntas */
    private function conservaLoRespondido(Consulta $consulta, array $preguntas): bool
    {
        $actuales = ConsultaPregunta::query()->where('consulta_id', $consulta->id)->with('opciones')->get();

        if (count($preguntas) !== $actuales->count()) {
            return false;
        }

        $nuevas = array_column($preguntas, null, 'id');

        return $actuales->every(function (ConsultaPregunta $p) use ($nuevas): bool {
            $nueva = $nuevas[$p->id] ?? null;

            return $nueva !== null && $nueva['texto'] === $p->texto
                && array_diff($p->opciones->map(fn (ConsultaOpcion $o): string => $o->texto)->all(), $nueva['opciones']) === [];
        });
    }
}
