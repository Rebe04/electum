<?php

declare(strict_types=1);

namespace App\Http\Requests\Referidos;

use App\Enums\Rol;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/**
 * Registrar una persona a nombre de quien registra (RF-REF-03), o del líder que elige el soporte
 * (RN-20); la autorización de datos es RN-12.
 */
final class RegistrarReferidoRequest extends DatosReferidoRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function referidoEditado(): ?Referido
    {
        return null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Usuario $quien */
        $quien = $this->user();

        return [
            ...parent::rules(),
            'autorizacion_datos' => config('campana.autorizacion_datos') ? ['accepted'] : ['nullable', 'boolean'],
            // El soporte nunca tiene personas a su nombre: elige el líder responsable (RN-20).
            ...($quien->soporte ? ['lider_id' => ['required', 'integer', Rule::exists(Usuario::class, 'id')->where(fn (Builder $consulta) => $consulta
                ->whereIn('rol', [Rol::Lider->value, Rol::Coordinador->value, Rol::Admin->value])
                ->where('soporte', false)
                ->where('activo', true))]] : []),
        ];
    }

    /** Líder elegido por el soporte; null para los demás, que registran a su nombre. */
    public function liderResponsable(): ?int
    {
        $lider = $this->validated('lider_id');

        return is_numeric($lider) ? (int) $lider : null;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'autorizacion_datos.accepted' => __('referidos.autorizacion')];
    }

    /** Con la autorización desactivada se guarda lo que se marcó (falso si no se envió). */
    public function autorizoDatos(): bool
    {
        return $this->boolean('autorizacion_datos');
    }
}
