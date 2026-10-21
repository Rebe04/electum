<?php

declare(strict_types=1);

namespace App\Http\Requests\Usuarios;

use App\Concerns\ReglasDeLugar;
use App\Concerns\ReglasDePersona;
use App\Enums\Rol;
use App\Models\Usuario;
use App\Support\Normalizador;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Alta individual de un usuario (RF-USU-03); el código vacío se asigna solo. El líder y el
 * coordinador se crean con su ficha completa (RF-FIC-03), salvo la foto.
 */
final class CrearUsuarioRequest extends DatosUsuarioRequest
{
    use ReglasDeLugar;
    use ReglasDePersona;

    public function authorize(): bool
    {
        return true;
    }

    protected function usuarioEditado(): ?Usuario
    {
        return null;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (! $this->conFicha()) {
            return;
        }

        $texto = fn (string $campo): ?string => ($valor = Str::squish(Normalizador::cadena($this->input($campo)))) === '' ? null : $valor;

        $this->merge([
            'cedula' => Normalizador::cedula($this->input('cedula')),
            'puesto_texto' => $texto('puesto_texto'),
            'barrio_texto' => $texto('barrio_texto'),
            'mesa' => $texto('mesa'),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        if (! $this->conFicha()) {
            return parent::rules();
        }

        return [
            ...parent::rules(),
            'nombre' => ['required', 'string', 'min:5', 'max:100'],
            'telefono' => $this->reglasTelefono(),
            'cedula' => [...$this->reglasCedula(), Rule::unique(Usuario::class, 'cedula')],
            ...$this->reglasLugar($this->input('municipio_id')),
            'mesa' => ['required', 'string', 'max:10'],
            ...$this->reglasBarrio($this->input('municipio_id')),
            'autorizacion_datos' => config('campana.autorizacion_datos') ? ['accepted'] : ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...parent::messages(), 'autorizacion_datos.accepted' => __('usuarios.ficha.autorizacion')];
    }

    /**
     * Ficha validada del líder o coordinador (como ActualizarFichaRequest::datos()); null para los
     * demás roles, que no la tienen.
     *
     * @return array{cedula: string, municipio_id: int, puesto_id: int|null, puesto_texto: string|null, mesa: string, barrio_id: int|null, barrio_texto: string|null, autorizacion_datos: bool}|null
     */
    public function ficha(): ?array
    {
        if (! $this->conFicha()) {
            return null;
        }

        $puesto = $this->validated('puesto_id');
        $puestoTexto = $this->validated('puesto_texto');
        $barrio = $this->validated('barrio_id');
        $barrioTexto = $this->validated('barrio_texto');

        return [
            'cedula' => (string) $this->validated('cedula'),
            'municipio_id' => (int) $this->validated('municipio_id'),
            'puesto_id' => is_numeric($puesto) ? (int) $puesto : null,
            'puesto_texto' => is_numeric($puesto) || ! is_string($puestoTexto) ? null : $puestoTexto,
            'mesa' => (string) $this->validated('mesa'),
            'barrio_id' => is_numeric($barrio) ? (int) $barrio : null,
            'barrio_texto' => is_numeric($barrio) || ! is_string($barrioTexto) ? null : $barrioTexto,
            'autorizacion_datos' => $this->boolean('autorizacion_datos'),
        ];
    }

    /** RF-USU-03: el equipo lleva ficha (Rol::conFicha); el admin y el candidato, no. */
    private function conFicha(): bool
    {
        $rol = $this->input('rol');

        return is_string($rol) && Rol::tryFrom($rol)?->llevaFicha() === true;
    }
}
