<?php

declare(strict_types=1);

namespace App\Http\Requests\Fichas;

use App\Concerns\ReglasDeLugar;
use App\Concerns\ReglasDePersona;
use App\Models\Usuario;
use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Ficha del líder (RF-FIC-03): nombre 5–100, teléfono y cédula obligatorios (la cédula única entre
 * usuarios), lugar de votación (RF-REF-02), mesa opcional, barrio y autorización de datos (RN-12).
 */
final class ActualizarFichaRequest extends FormRequest
{
    use ReglasDeLugar;
    use ReglasDePersona;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $texto = fn (string $campo): ?string => ($valor = Str::squish(Normalizador::cadena($this->input($campo)))) === '' ? null : $valor;

        $this->merge([
            'nombre' => Str::squish(Normalizador::cadena($this->input('nombre'))),
            'cedula' => Normalizador::cedula($this->input('cedula')),
            'telefono' => Normalizador::telefono($this->input('telefono')),
            'puesto_texto' => $texto('puesto_texto'),
            'mesa' => $texto('mesa'),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $lider = $this->lider();

        return [
            'nombre' => ['required', 'string', 'min:5', 'max:100'],
            'cedula' => [...$this->reglasCedula(), Rule::unique(Usuario::class, 'cedula')->ignore($lider->id)],
            'telefono' => $this->reglasTelefono(),
            ...$this->reglasLugar($this->input('municipio_id'), $lider->puesto_id),
            'mesa' => ['nullable', 'string', 'max:10'],
            'barrio_id' => $this->reglasBarrio($lider->barrio_id),
            'autorizacion_datos' => config('campana.autorizacion_datos') ? ['accepted'] : ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['autorizacion_datos.accepted' => __('usuarios.ficha.autorizacion')];
    }

    /**
     * @return array{nombre: string, cedula: string, telefono: string, municipio_id: int, puesto_id: int|null, puesto_texto: string|null, mesa: string|null, barrio_id: int, autorizacion_datos: bool}
     */
    public function datos(): array
    {
        $puesto = $this->validated('puesto_id');
        $texto = $this->validated('puesto_texto');
        $mesa = $this->validated('mesa');

        return [
            'nombre' => (string) $this->validated('nombre'),
            'cedula' => (string) $this->validated('cedula'),
            'telefono' => (string) $this->validated('telefono'),
            'municipio_id' => (int) $this->validated('municipio_id'),
            'puesto_id' => is_numeric($puesto) ? (int) $puesto : null,
            'puesto_texto' => is_numeric($puesto) || ! is_string($texto) ? null : $texto,
            'mesa' => is_string($mesa) ? $mesa : null,
            'barrio_id' => (int) $this->validated('barrio_id'),
            'autorizacion_datos' => $this->boolean('autorizacion_datos'),
        ];
    }

    private function lider(): Usuario
    {
        $lider = $this->route('usuario');

        return $lider instanceof Usuario ? $lider : throw new LogicException('La ruta debe enlazar un usuario.');
    }
}
