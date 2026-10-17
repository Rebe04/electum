<?php

declare(strict_types=1);

namespace App\Http\Requests\Testigos;

use App\Concerns\ReglasDePersona;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use App\Models\Testigo;
use App\Rules\Mesas;
use App\Support\MesasParser;
use App\Support\Normalizador;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Crear o editar un testigo (RF-TES-01, RF-TES-02): puesto y responsabilidad activos (o los
 * actuales), mesas contra las del puesto, cédula única entre testigos, correo en minúsculas.
 */
final class GuardarTestigoRequest extends FormRequest
{
    use ReglasDePersona;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $opcional = fn (string $campo): ?string => ($v = Str::squish(Normalizador::cadena($this->input($campo)))) === '' ? null : $v;

        $this->merge([
            'nombre_completo' => Str::squish(Normalizador::cadena($this->input('nombre_completo'))),
            'cedula' => Normalizador::cedula($this->input('cedula')),
            'telefono' => Normalizador::telefono($this->input('telefono')),
            'correo' => ($correo = $opcional('correo')) === null ? null : mb_strtolower($correo),
            'observaciones' => $opcional('observaciones'),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $actual = $this->testigo();
        $puesto = Puesto::query()->find(filter_var($this->input('puesto_id'), FILTER_VALIDATE_INT) ?: 0);
        $activoOActual = fn (?int $id) => fn (Builder $consulta) => $consulta->where('activo', true)
            ->when($id, fn (Builder $q, int $actual) => $q->orWhere('id', $actual));

        return [
            'nombre_completo' => ['required', 'string', 'min:5', 'max:120'],
            'cedula' => [...$this->reglasCedula(), Rule::unique(Testigo::class, 'cedula')->ignore($actual?->id)],
            'telefono' => $this->reglasTelefono(),
            'correo' => ['nullable', 'string', 'max:120', 'email'],
            'puesto_id' => ['required', 'integer', Rule::exists(Puesto::class, 'id')->where($activoOActual($actual?->puesto_id))],
            'responsabilidad_id' => ['required', 'integer', Rule::exists(Responsabilidad::class, 'id')->where($activoOActual($actual?->responsabilidad_id))],
            // `string` primero: un valor que no es texto no llega a la regla de mesas.
            'mesas' => ['nullable', 'string', 'max:200', 'bail', new Mesas($puesto?->mesas)],
            'observaciones' => ['nullable', 'string', 'max:300'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'puesto_id.*' => __('testigos.puesto'),
            'responsabilidad_id.*' => __('testigos.responsabilidad'),
            'correo.email' => __('testigos.correo'),
        ];
    }

    /**
     * @return array{nombre_completo: string, cedula: string, telefono: string, correo: string|null, puesto_id: int, responsabilidad_id: int, mesas: list<int>|null, observaciones: string|null}
     */
    public function datos(): array
    {
        $puesto = Puesto::query()->findOrFail((int) $this->validated('puesto_id'));
        $mesas = MesasParser::leer((string) ($this->validated('mesas') ?? ''), $puesto->mesas);
        $correo = $this->validated('correo');
        $observaciones = $this->validated('observaciones');

        return [
            'nombre_completo' => (string) $this->validated('nombre_completo'),
            'cedula' => (string) $this->validated('cedula'),
            'telefono' => (string) $this->validated('telefono'),
            'correo' => is_string($correo) ? $correo : null,
            'puesto_id' => $puesto->id,
            'responsabilidad_id' => (int) $this->validated('responsabilidad_id'),
            'mesas' => $mesas === [] ? null : $mesas,
            'observaciones' => is_string($observaciones) ? $observaciones : null,
        ];
    }

    private function testigo(): ?Testigo
    {
        $testigo = $this->route('testigo');

        return $testigo instanceof Testigo ? $testigo : null;
    }
}
