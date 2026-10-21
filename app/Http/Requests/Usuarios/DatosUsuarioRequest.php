<?php

declare(strict_types=1);

namespace App\Http\Requests\Usuarios;

use App\Enums\Rol;
use App\Models\Usuario;
use App\Rules\CodigoLibre;
use App\Support\Normalizador;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Datos de un usuario en el formulario de Usuarios (RF-USU-03, RF-USU-05). Los testigos se
 * gestionan en su módulo; la marca de soporte solo se pone por consola (RN-20).
 */
abstract class DatosUsuarioRequest extends FormRequest
{
    /** Formato del código (RF-USU-01), ya en mayúsculas. */
    public const string FORMATO_CODIGO = '/^[A-Z0-9][A-Z0-9-]{0,19}$/';

    /** Usuario que se edita; null al crear. */
    abstract protected function usuarioEditado(): ?Usuario;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nombre' => Str::squish(Normalizador::cadena($this->input('nombre'))),
            'codigo' => Str::upper(trim(Normalizador::cadena($this->input('codigo')))),
            'telefono' => Normalizador::telefono($this->input('telefono')),
            'correo' => ($correo = Str::lower(trim(Normalizador::cadena($this->input('correo'))))) === '' ? null : $correo,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $editado = $this->usuarioEditado();

        return [
            'rol' => ['required', Rule::enum(Rol::class)->except([Rol::Testigo])],
            'nombre' => ['required', 'string', 'min:3', 'max:100'],
            'codigo' => [$editado === null ? 'nullable' : 'required', 'string', 'regex:'.self::FORMATO_CODIGO, new CodigoLibre($editado)],
            'telefono' => ['nullable', 'digits_between:7,10'],
            'correo' => ['nullable', 'email:rfc', 'max:120'],
            'coordinador_id' => [
                'exclude_unless:rol,'.Rol::Lider->value,
                'nullable',
                'integer',
                Rule::notIn($editado === null ? [] : [$editado->id]),
                // Uno nuevo debe estar activo; el que ya tenía se conserva aunque esté inactivo (RF-USU-08).
                Rule::exists(Usuario::class, 'id')->where('rol', Rol::Coordinador->value)->where(
                    fn (Builder $consulta): Builder => $consulta->where('activo', true)
                        ->when($editado?->coordinador_id, fn (Builder $consulta, int $actual): Builder => $consulta->orWhere('id', $actual)),
                ),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['coordinador_id.not_in' => __('usuarios.propio_coordinador')];
    }

    /**
     * Datos validados listos para guardar; sin coordinador si el rol no es líder.
     *
     * @return array{rol: Rol, nombre: string, codigo: string|null, telefono: string|null, correo: string|null, coordinador_id: int|null}
     */
    public function datos(): array
    {
        $rol = $this->enum('rol', Rol::class) ?? Rol::Lider;
        $codigo = $this->validated('codigo');
        $coordinador = $this->validated('coordinador_id');

        return [
            'rol' => $rol,
            'nombre' => (string) $this->validated('nombre'),
            'codigo' => is_string($codigo) && $codigo !== '' ? $codigo : null,
            'telefono' => is_string($this->validated('telefono')) ? $this->validated('telefono') : null,
            // Solo quien recibe recordatorios tiene correo (RF-AGE-07); a los demás se les quita.
            'correo' => $rol->recibeRecordatorios() && is_string($this->validated('correo')) ? $this->validated('correo') : null,
            'coordinador_id' => $rol === Rol::Lider && is_numeric($coordinador) ? (int) $coordinador : null,
        ];
    }
}
