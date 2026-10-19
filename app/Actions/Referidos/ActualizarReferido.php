<?php

declare(strict_types=1);

namespace App\Actions\Referidos;

use App\Enums\EstadoCedula;
use App\Enums\EstadoReferido;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edita un registro y, si lo pide un supervisor, lo reasigna (RF-REF-06). Un descartado no se
 * edita (salvo el soporte, RN-20). Si cambian la cédula o el líder de un registro activo, se
 * revisa el duplicado frente al líder destino como al registrar. La auditoría la escribe
 * App\Observers\ReferidoObserver.
 */
final class ActualizarReferido
{
    public function __construct(private readonly RevisarCedula $revisarCedula) {}

    /**
     * @param  array{nombre_completo: string, cedula: string, telefono: string, municipio_id: int, puesto_id: int|null, puesto_texto: string|null, mesa: string|null, barrio_id: int|null, barrio_texto: string|null}  $datos
     *
     * @throws ValidationException
     */
    public function handle(Usuario $quien, Referido $referido, array $datos, ?int $liderDestino, bool $confirmado): void
    {
        $activo = $referido->estado === EstadoReferido::Activo;

        if (! $activo && ! $quien->soporte) {
            throw ValidationException::withMessages(['estado' => __('referidos.editar_descartado')]);
        }

        $lider = $liderDestino ?? $referido->lider_id;
        $mensajePropio = __($lider === $quien->id ? 'referidos.cedula_propia' : 'referidos.cedula_del_lider');

        if ($activo && ($datos['cedula'] !== $referido->cedula || $lider !== $referido->lider_id)) {
            $estado = $this->revisarCedula->handle($datos['cedula'], $lider, $referido->id);

            if ($estado === EstadoCedula::Propio) {
                throw ValidationException::withMessages(['cedula' => $mensajePropio]);
            }

            if ($estado === EstadoCedula::Duplicado && ! $confirmado) {
                throw ValidationException::withMessages(['confirmar_duplicado' => __('referidos.confirmar_duplicado')]);
            }
        }

        $referido->fill([
            ...$datos,
            'lider_id' => $lider,
            'actualizado_en' => now(),
            'actualizado_por' => $quien->id,
        ]);

        try {
            DB::transaction(function () use ($quien, $referido): void {
                // Un descarte pudo confirmarse después de cargar el registro: se revisa con la fila bloqueada.
                $estado = Referido::query()->whereKey($referido->id)->lockForUpdate()->toBase()->value('estado');

                if ($estado !== EstadoReferido::Activo->value && ! $quien->soporte) {
                    throw ValidationException::withMessages(['estado' => __('referidos.editar_descartado')]);
                }

                $referido->save();
            });
        } catch (UniqueConstraintViolationException) {
            // Otro envío activó la misma cédula para ese líder (índice único parcial líder + cédula).
            throw ValidationException::withMessages(['cedula' => $mensajePropio]);
        }
    }
}
