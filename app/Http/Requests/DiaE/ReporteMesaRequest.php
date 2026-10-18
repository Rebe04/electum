<?php

declare(strict_types=1);

namespace App\Http\Requests\DiaE;

use App\Models\Candidato;
use App\Models\ReporteMesa;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Queries\DiaE;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

/**
 * Reporte E-14 de una mesa (RF-DIA-04). Un reintento con el `cliente_id` de un reporte ya guardado
 * no se vuelve a validar: se responde con ese reporte (idempotencia de la cola sin señal).
 */
final class ReporteMesaRequest extends FormRequest
{
    public const int MAXIMO_KB = 1536;

    public const int MAXIMO_VOTOS = 5000;

    /** Mesa más alta cuando el puesto no tiene mesas definidas. */
    public const int MESA_MAXIMA = 500;

    private const string CLIENTE_ID = '/^[a-z0-9-]{8,64}$/';

    private ?Testigo $testigo = null;

    /** @var Collection<int, Candidato>|null */
    private ?Collection $candidatos = null;

    private ReporteMesa|false|null $repetido = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $cliente = $this->input('cliente_id');

        if (is_string($cliente)) {
            $this->merge(['cliente_id' => strtolower(trim($cliente))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $cliente = ['required', 'string', 'regex:'.self::CLIENTE_ID];

        if ($this->repetido() !== null) {
            return ['cliente_id' => $cliente];
        }

        $mesas = app(DiaE::class)->mesasPermitidas($this->testigo());
        $numero = ['required', 'integer', 'between:0,'.self::MAXIMO_VOTOS];
        $reglas = [
            'cliente_id' => $cliente,
            'mesa' => ['required', 'integer', $mesas === null ? 'between:1,'.self::MESA_MAXIMA : Rule::in($mesas)],
            'sufragantes' => ['nullable', 'integer', 'between:0,'.self::MAXIMO_VOTOS],
            'votos_urna' => $numero,
            'blanco' => $numero,
            'nulos' => $numero,
            'no_marcados' => $numero,
            'votos' => ['nullable', 'array'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'foto' => [
                'nullable',
                Rule::requiredIf(fn (): bool => ! $this->tieneReportePrevio()),
                File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(self::MAXIMO_KB),
            ],
        ];

        foreach ($this->candidatos() as $candidato) {
            $reglas["votos.{$candidato->id}"] = $numero;
        }

        return $reglas;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['mesa.in' => (string) __('dia.mesa_no_permitida')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $nombres = [];

        foreach (['mesa', 'cliente_id', 'sufragantes', 'votos_urna', 'blanco', 'nulos', 'no_marcados', 'observaciones', 'foto'] as $campo) {
            $nombres[$campo] = (string) __("dia.campos.{$campo}");
        }

        foreach ($this->candidatos() as $candidato) {
            $nombres["votos.{$candidato->id}"] = (string) __('dia.campos.votos_de', ['candidato' => $candidato->nombre]);
        }

        return $nombres;
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->repetido() === null && $this->candidatos()->isEmpty()) {
                    $validator->errors()->add('votos', (string) __('dia.sin_candidatos'));
                }
            },
        ];
    }

    /** El testigo activo del usuario (el Gate `reportar-e14` ya lo exige). */
    public function testigo(): Testigo
    {
        if ($this->testigo === null) {
            /** @var Usuario $usuario */
            $usuario = $this->user();
            $this->testigo = app(DiaE::class)->testigoDe($usuario) ?? abort(403);
        }

        return $this->testigo;
    }

    /** Reporte de este testigo ya guardado con el mismo `cliente_id` (reintento), o null. */
    public function repetido(): ?ReporteMesa
    {
        if ($this->repetido === null) {
            $cliente = $this->input('cliente_id');
            $this->repetido = is_string($cliente) && preg_match(self::CLIENTE_ID, $cliente) === 1
                ? ReporteMesa::query()->where('testigo_id', $this->testigo()->id)->where('cliente_id', $cliente)->first() ?? false
                : false;
        }

        return $this->repetido === false ? null : $this->repetido;
    }

    /**
     * Candidatos activos, en el orden del tarjetón: los únicos que se reportan.
     *
     * @return Collection<int, Candidato>
     */
    public function candidatos(): Collection
    {
        return $this->candidatos ??= app(DiaE::class)->candidatosActivos();
    }

    /**
     * Datos validados del reporte (sin la foto ni los votos por candidato).
     *
     * @return array{mesa: int, cliente_id: string, sufragantes: int|null, votos_urna: int, blanco: int, nulos: int, no_marcados: int, observaciones: string|null}
     */
    public function datos(): array
    {
        $observaciones = $this->validated('observaciones');
        $sufragantes = $this->validated('sufragantes');

        return [
            'mesa' => $this->entero('mesa'),
            'cliente_id' => (string) $this->validated('cliente_id'),
            'sufragantes' => $sufragantes === null ? null : (int) $sufragantes,
            'votos_urna' => $this->entero('votos_urna'),
            'blanco' => $this->entero('blanco'),
            'nulos' => $this->entero('nulos'),
            'no_marcados' => $this->entero('no_marcados'),
            'observaciones' => is_string($observaciones) && trim($observaciones) !== '' ? trim($observaciones) : null,
        ];
    }

    /**
     * Votos de cada candidato activo (los demás que vengan se ignoran).
     *
     * @return array<int, int>
     */
    public function votos(): array
    {
        $votos = [];

        foreach ($this->candidatos() as $candidato) {
            $votos[$candidato->id] = $this->entero("votos.{$candidato->id}");
        }

        return $votos;
    }

    public function foto(): ?UploadedFile
    {
        $foto = $this->file('foto');

        return $foto instanceof UploadedFile ? $foto : null;
    }

    private function tieneReportePrevio(): bool
    {
        // Dentro del rango de la columna (smallint): un número enorme no debe romper la consulta.
        $mesa = filter_var($this->input('mesa'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 32767]]);

        return $mesa !== false && ReporteMesa::query()
            ->where('testigo_id', $this->testigo()->id)
            ->where('puesto_id', $this->testigo()->puesto_id)
            ->where('mesa', $mesa)
            ->exists();
    }

    private function entero(string $clave): int
    {
        $valor = $this->validated($clave);

        return is_numeric($valor) ? (int) $valor : 0;
    }
}
