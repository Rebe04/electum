<?php

declare(strict_types=1);

namespace App\Actions\Referidos;

use App\Enums\EstadoCedula;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra una persona a nombre de quien registra (RF-REF-03). La misma cédula del mismo líder
 * se rechaza; la de otro líder pide confirmación y queda como duplicado. Los mensajes nunca
 * dicen quién la tiene. La auditoría la escribe App\Observers\ReferidoObserver.
 */
final class RegistrarReferido
{
    public function __construct(private readonly RevisarCedula $revisarCedula) {}

    /**
     * @param  array{nombre_completo: string, cedula: string, telefono: string, municipio_id: int, puesto_id: int|null, puesto_texto: string|null, mesa: string|null, barrio_id: int|null, barrio_texto: string|null}  $datos
     * @return array{referido: Referido, duplicado: bool}
     *
     * @throws ValidationException
     */
    public function handle(Usuario $quien, array $datos, bool $autorizo, bool $confirmado, ?Usuario $lider = null): array
    {
        // El soporte registra a nombre del líder que eligió (RN-20); los demás, a su nombre.
        $lider ??= $quien;
        $propio = __($lider->is($quien) ? 'referidos.cedula_propia' : 'referidos.cedula_del_lider');
        $estado = $this->revisarCedula->handle($datos['cedula'], $lider->id);

        if ($estado === EstadoCedula::Propio) {
            throw ValidationException::withMessages(['cedula' => $propio]);
        }

        if ($estado === EstadoCedula::Duplicado && ! $confirmado) {
            throw ValidationException::withMessages(['confirmar_duplicado' => __('referidos.confirmar_duplicado')]);
        }

        try {
            $referido = DB::transaction(fn (): Referido => Referido::query()->create([
                ...$datos,
                'lider_id' => $lider->id,
                'registrado_por' => $quien->id,
                'autorizacion_datos' => $autorizo,
            ]));
        } catch (UniqueConstraintViolationException) {
            // Otro envío del mismo líder entró primero (índice único parcial líder + cédula).
            throw ValidationException::withMessages(['cedula' => $propio]);
        }

        return ['referido' => $referido, 'duplicado' => $estado === EstadoCedula::Duplicado];
    }
}
