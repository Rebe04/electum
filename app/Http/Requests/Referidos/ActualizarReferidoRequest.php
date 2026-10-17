<?php

declare(strict_types=1);

namespace App\Http\Requests\Referidos;

use App\Enums\Rol;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use LogicException;

/**
 * Editar un registro (RF-REF-06). Conserva el puesto, el barrio y el líder actuales aunque estén
 * inactivos. Solo un supervisor reasigna el líder; si un líder envía `lider_id`, se ignora.
 * La autorización de datos no se pide al editar.
 */
final class ActualizarReferidoRequest extends DatosReferidoRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function referidoEditado(): Referido
    {
        $referido = $this->route('referido');

        if (! $referido instanceof Referido) {
            throw new LogicException('La ruta debe enlazar un referido.');
        }

        return $referido;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Usuario $quien */
        $quien = $this->user();

        return [
            ...parent::rules(),
            ...($quien->rol->esSupervisor() ? ['lider_id' => ['sometimes', 'required', 'integer', $this->liderPermitido($quien)]] : []),
        ];
    }

    /** Líder destino elegido por un supervisor; null si se conserva el actual. */
    public function liderDestino(): ?int
    {
        $lider = $this->validated('lider_id');

        return is_numeric($lider) ? (int) $lider : null;
    }

    /**
     * El líder actual, o un usuario de su alcance (RN-03) con rol líder, coordinador o admin, activo
     * y que no sea el soporte. El soporte también puede elegir uno inactivo (RN-20).
     */
    private function liderPermitido(Usuario $quien): Exists
    {
        $actual = $this->referidoEditado()->lider_id;

        return Rule::exists(Usuario::class, 'id')->where(fn (Builder $consulta) => $consulta
            ->where('id', $actual)
            ->orWhere(fn (Builder $otro) => $otro
                ->whereIn('rol', [Rol::Lider->value, Rol::Coordinador->value, Rol::Admin->value])
                ->where('soporte', false)
                ->when(! $quien->soporte, fn (Builder $q) => $q->where('activo', true))
                ->when($quien->rol === Rol::Coordinador, fn (Builder $q) => $q->where(fn (Builder $alcance) => $alcance
                    ->where('id', $quien->id)
                    ->orWhere('coordinador_id', $quien->id)))));
    }
}
