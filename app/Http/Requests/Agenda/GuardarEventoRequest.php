<?php

declare(strict_types=1);

namespace App\Http\Requests\Agenda;

use App\Enums\PrioridadEvento;
use App\Enums\Rol;
use App\Enums\TipoEvento;
use App\Models\AgendaEvento;
use App\Models\Usuario;
use App\Support\Normalizador;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Crear o editar un evento (RF-AGE-03). Al editar no se cambian la fecha ni la hora: eso es
 * reprogramar (RF-AGE-04). El cruce de horario lo revisa la acción.
 */
final class GuardarEventoRequest extends FormRequest
{
    use ReglasDeHorario;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $texto = fn (string $campo): ?string => ($valor = Str::squish(Normalizador::cadena($this->input($campo)))) === '' ? null : $valor;

        $this->merge([
            'titulo' => Str::squish(Normalizador::cadena($this->input('titulo'))),
            'lugar' => Str::squish(Normalizador::cadena($this->input('lugar'))),
            'objetivo' => $texto('objetivo'),
            'nota' => $texto('nota'),
            'solicitante_nombre' => $texto('solicitante_nombre'),
            'solicitante_organizacion' => $texto('solicitante_organizacion'),
            'solicitante_telefono' => Normalizador::telefono($this->input('solicitante_telefono')),
            'hora_fin' => $texto('hora_fin'),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $editando = $this->evento() !== null;

        return [
            'titulo' => ['required', 'string', 'min:3', 'max:120'],
            'tipo' => ['required', Rule::enum(TipoEvento::class)],
            ...($editando ? [] : $this->reglasHorario()),
            'lugar' => ['required', 'string', 'min:3', 'max:200'],
            'objetivo' => ['nullable', 'string', 'max:500'],
            'nota' => ['nullable', 'string', 'max:500'],
            'solicitante_nombre' => ['nullable', 'string', 'max:120'],
            'solicitante_organizacion' => ['nullable', 'string', 'max:120'],
            'solicitante_telefono' => ['nullable', 'digits_between:7,10'],
            'responsable_id' => ['nullable', 'integer', Rule::exists(Usuario::class, 'id')->where(
                fn (Builder $q): Builder => $q->whereIn('rol', [Rol::Lider->value, Rol::Coordinador->value])->where('activo', true)->where('soporte', false)
                    ->when($this->evento()?->responsable_id, fn (Builder $q, int $actual): Builder => $q->orWhere('id', $actual)),
            )],
            'asistentes_estimados' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'prioridad' => ['required', Rule::enum(PrioridadEvento::class)],
            'recordatorio_minutos' => ['required', 'integer', Rule::in(AgendaEvento::RECORDATORIOS)],
            'confirmar_cruce' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [...$this->mensajesHorario(), 'responsable_id.exists' => __('agenda.responsable_invalido')];
    }

    /** @return array<string, mixed> columnas del evento (sin el horario) */
    public function datos(): array
    {
        $entero = fn (string $campo): ?int => is_numeric($v = $this->validated($campo)) ? (int) $v : null;
        $texto = fn (string $campo): ?string => is_string($v = $this->validated($campo)) ? $v : null;

        return [
            'titulo' => (string) $this->validated('titulo'),
            'tipo' => TipoEvento::from((string) $this->validated('tipo')),
            'lugar' => (string) $this->validated('lugar'),
            'objetivo' => $texto('objetivo'),
            'nota' => $texto('nota'),
            'solicitante_nombre' => $texto('solicitante_nombre'),
            'solicitante_organizacion' => $texto('solicitante_organizacion'),
            'solicitante_telefono' => $texto('solicitante_telefono'),
            'responsable_id' => $entero('responsable_id'),
            'asistentes_estimados' => $entero('asistentes_estimados'),
            'prioridad' => PrioridadEvento::from((string) $this->validated('prioridad')),
            'recordatorio_minutos' => (int) $this->validated('recordatorio_minutos'),
        ];
    }

    public function confirmaCruce(): bool
    {
        return $this->boolean('confirmar_cruce');
    }

    private function evento(): ?AgendaEvento
    {
        $evento = $this->route('evento');

        return $evento instanceof AgendaEvento ? $evento : null;
    }
}
