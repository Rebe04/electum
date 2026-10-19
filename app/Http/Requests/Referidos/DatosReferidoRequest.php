<?php

declare(strict_types=1);

namespace App\Http\Requests\Referidos;

use App\Concerns\ReglasDeLugar;
use App\Concerns\ReglasDePersona;
use App\Models\Referido;
use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Datos de una persona referenciada (RF-REF-01, RF-REF-02), normalizados antes de validar
 * (RN-06 a RN-08).
 */
abstract class DatosReferidoRequest extends FormRequest
{
    use ReglasDeLugar;
    use ReglasDePersona;

    /** Registro que se edita; null al registrar. */
    abstract protected function referidoEditado(): ?Referido;

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nombre_completo' => Str::squish(Normalizador::cadena($this->input('nombre_completo'))),
            'cedula' => Normalizador::cedula($this->input('cedula')),
            'telefono' => Normalizador::telefono($this->input('telefono')),
            'puesto_texto' => self::textoOpcional($this->input('puesto_texto')),
            'barrio_texto' => self::textoOpcional($this->input('barrio_texto')),
            'mesa' => self::textoOpcional($this->input('mesa')),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $editado = $this->referidoEditado();

        return [
            'nombre_completo' => $this->reglasNombre(),
            'cedula' => $this->reglasCedula(),
            'telefono' => $this->reglasTelefono(),
            ...$this->reglasLugar($this->input('municipio_id'), $editado?->puesto_id),
            'mesa' => ['nullable', 'string', 'max:10'],
            ...$this->reglasBarrio($this->input('municipio_id'), $editado?->barrio_id),
            'confirmar_duplicado' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['confirmar_duplicado.boolean' => __('referidos.confirmar_invalido')];
    }

    /**
     * Datos validados listos para guardar; el texto del puesto o del barrio solo queda si no hay uno
     * de la lista.
     *
     * @return array{nombre_completo: string, cedula: string, telefono: string, municipio_id: int, puesto_id: int|null, puesto_texto: string|null, mesa: string|null, barrio_id: int|null, barrio_texto: string|null}
     */
    public function datos(): array
    {
        $puesto = $this->validated('puesto_id');
        $texto = $this->validated('puesto_texto');
        $mesa = $this->validated('mesa');
        $barrio = $this->validated('barrio_id');
        $barrioTexto = $this->validated('barrio_texto');

        return [
            'nombre_completo' => (string) $this->validated('nombre_completo'),
            'cedula' => (string) $this->validated('cedula'),
            'telefono' => (string) $this->validated('telefono'),
            'municipio_id' => (int) $this->validated('municipio_id'),
            'puesto_id' => is_numeric($puesto) ? (int) $puesto : null,
            'puesto_texto' => is_numeric($puesto) || ! is_string($texto) ? null : $texto,
            'mesa' => is_string($mesa) ? $mesa : null,
            'barrio_id' => is_numeric($barrio) ? (int) $barrio : null,
            'barrio_texto' => is_numeric($barrio) || ! is_string($barrioTexto) ? null : $barrioTexto,
        ];
    }

    /** Si el registro debe guardarse aunque otro líder ya tenga la cédula (RF-REF-03). */
    public function confirmaDuplicado(): bool
    {
        return $this->boolean('confirmar_duplicado');
    }

    /** Espacios colapsados (RN-08); vacío ⇒ null. */
    private static function textoOpcional(mixed $valor): ?string
    {
        $texto = Str::squish(Normalizador::cadena($valor));

        return $texto === '' ? null : $texto;
    }
}
