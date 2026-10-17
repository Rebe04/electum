<?php

declare(strict_types=1);

namespace App\Http\Requests\Importacion;

use App\Enums\Rol;
use App\Models\Usuario;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Revisar o guardar una importación (RF-IMP-02, RF-IMP-05, RF-IMP-06): el archivo (hasta 9 MB), el
 * líder destino (supervisores; el líder siempre él mismo; el soporte debe elegir uno), qué hacer
 * con los duplicados y, al guardar, la autorización de datos (RN-12).
 */
final class ImportarReferidosRequest extends FormRequest
{
    public const int MAXIMO_KB = 9 * 1024;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Usuario $quien */
        $quien = $this->user();
        $guardar = $this->boolean('guardar');

        return [
            'archivo' => ['required', 'file', 'max:'.self::MAXIMO_KB],
            'duplicados' => ['nullable', Rule::in(['omitir', 'marcar'])],
            'guardar' => ['boolean'],
            'autorizacion_datos' => $guardar && config('campana.autorizacion_datos') ? ['accepted'] : ['nullable', 'boolean'],
            ...($quien->rol->esSupervisor() ? ['lider_id' => [$quien->soporte ? 'required' : 'nullable', 'integer', $this->destinoPermitido($quien)]] : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'autorizacion_datos.accepted' => __('referidos.autorizacion'),
            'lider_id.required' => __('importacion.lider_id'),
            'lider_id.exists' => __('importacion.lider_id'),
        ];
    }

    public function archivo(): UploadedFile
    {
        $archivo = $this->file('archivo');

        return $archivo instanceof UploadedFile ? $archivo : abort(422);
    }

    /** El líder que se elige; el líder carga siempre a su nombre y el supervisor, por defecto, al suyo. */
    public function liderDestino(): Usuario
    {
        /** @var Usuario $quien */
        $quien = $this->user();
        $elegido = $this->validated('lider_id');

        return is_numeric($elegido) ? Usuario::query()->findOrFail((int) $elegido) : $quien;
    }

    public function marcarDuplicados(): bool
    {
        return $this->validated('duplicados') === 'marcar';
    }

    /** Con la autorización desactivada se guarda lo que se marcó (falso si no se envió), como al registrar. */
    public function autorizoDatos(): bool
    {
        return $this->boolean('autorizacion_datos');
    }

    public function guardar(): bool
    {
        return $this->boolean('guardar');
    }

    /** Activos del alcance (RN-03) que pueden tener personas: ni testigos, ni encuestadores, ni el soporte. */
    private function destinoPermitido(Usuario $quien): Exists
    {
        return Rule::exists(Usuario::class, 'id')->where(fn (Builder $consulta) => $consulta
            ->whereIn('rol', [Rol::Lider->value, Rol::Coordinador->value, Rol::Admin->value])
            ->where('soporte', false)
            ->where('activo', true)
            ->when($quien->rol === Rol::Coordinador, fn (Builder $q) => $q->where(fn (Builder $alcance) => $alcance
                ->where('id', $quien->id)
                ->orWhere('coordinador_id', $quien->id))));
    }
}
