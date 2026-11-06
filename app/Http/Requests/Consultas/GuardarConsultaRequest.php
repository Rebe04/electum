<?php

declare(strict_types=1);

namespace App\Http\Requests\Consultas;

use App\Support\Normalizador;
use App\Support\PreguntasConsulta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Crear o editar una consulta (RF-CON-03): nombre y preguntas (1 a 50, cada una con 2 a 50 opciones,
 * sin repetir), como máximo una principal y la opción de la campaña, que debe ser una de sus opciones.
 * Lo que depende de las respuestas ya guardadas lo revisa la acción, bajo bloqueo.
 */
final class GuardarConsultaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** RN-08 en cada texto; las líneas vacías no son opciones. */
    protected function prepareForValidation(): void
    {
        $preguntas = $this->input('preguntas');
        $campana = Str::squish(Normalizador::cadena($this->input('opcion_campana')));

        $this->merge([
            'nombre' => Str::squish(Normalizador::cadena($this->input('nombre'))),
            'opcion_campana' => $campana === '' ? null : $campana,
            'preguntas' => is_array($preguntas) ? array_values(array_map(fn (mixed $p): mixed => is_array($p) ? [
                'id' => is_numeric($p['id'] ?? null) ? (int) $p['id'] : null,
                'texto' => Str::squish(Normalizador::cadena($p['texto'] ?? null)),
                'opciones' => is_array($p['opciones'] ?? null) ? array_values(array_filter(
                    array_map(fn (mixed $o): string => Str::squish(Normalizador::cadena($o)), $p['opciones']),
                    fn (string $o): bool => $o !== '',
                )) : [],
                'principal' => filter_var($p['principal'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ] : $p, $preguntas)) : $preguntas,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:80'],
            'preguntas' => ['present', 'array', 'min:1', 'max:'.PreguntasConsulta::MAX_PREGUNTAS],
            'preguntas.*' => ['array'],
            'preguntas.*.id' => ['nullable', 'integer'],
            'preguntas.*.texto' => ['required', 'string', 'max:200'],
            'preguntas.*.opciones' => ['array', 'min:2', 'max:'.PreguntasConsulta::MAX_OPCIONES],
            'preguntas.*.opciones.*' => ['string', 'max:120'],
            'preguntas.*.principal' => ['boolean'],
            'opcion_campana' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'preguntas.present' => (string) __('consultas.min_preguntas'),
            'preguntas.array' => (string) __('consultas.min_preguntas'),
            'preguntas.min' => (string) __('consultas.min_preguntas'),
            'preguntas.max' => (string) __('consultas.max_preguntas'),
            'preguntas.*.texto.required' => (string) __('consultas.pregunta_vacia'),
            'preguntas.*.texto.max' => (string) __('consultas.pregunta_larga'),
            'preguntas.*.opciones.min' => (string) __('consultas.min_opciones'),
            'preguntas.*.opciones.array' => (string) __('consultas.min_opciones'),
            'preguntas.*.opciones.max' => (string) __('consultas.max_opciones'),
            'preguntas.*.opciones.*.max' => (string) __('consultas.opcion_larga', ['n' => ':position']),
        ];
    }

    /**
     * Preguntas y opciones repetidas sin distinguir mayúsculas, una sola principal y la opción de la
     * campaña dentro de ella.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $preguntas = $this->preguntas();
            $textos = [];
            $ids = array_filter(array_column($preguntas, 'id'));

            if (count($ids) !== count(array_unique($ids))) {
                $validator->errors()->add('preguntas', (string) __('consultas.pregunta_duplicada'));
            }

            foreach ($preguntas as $i => $pregunta) {
                $clave = mb_strtolower($pregunta['texto']);

                if (isset($textos[$clave])) {
                    $validator->errors()->add("preguntas.{$i}.texto", (string) __('consultas.pregunta_repetida', ['n' => $i + 1]));
                }

                $textos[$clave] = true;
                $vistas = [];

                foreach ($pregunta['opciones'] as $opcion) {
                    $otra = mb_strtolower($opcion);

                    if (isset($vistas[$otra])) {
                        $validator->errors()->add("preguntas.{$i}.opciones", (string) __('consultas.opcion_repetida', ['opcion' => $opcion, 'n' => $i + 1]));

                        break;
                    }

                    $vistas[$otra] = true;
                }
            }

            $principales = array_values(array_filter($preguntas, fn (array $p): bool => $p['principal']));

            if (count($principales) > 1) {
                $validator->errors()->add('preguntas', (string) __('consultas.una_principal'));
            }

            $campana = $this->input('opcion_campana');

            if (is_string($campana) && ! in_array($campana, $principales[0]['opciones'] ?? [], true)) {
                $validator->errors()->add('opcion_campana', (string) __('consultas.propio_fuera'));
            }
        }];
    }

    /** @return array{nombre: string, preguntas: list<array{id: int|null, texto: string, opciones: list<string>, principal: bool}>, opcion_campana: string|null} */
    public function datos(): array
    {
        $campana = $this->input('opcion_campana');

        return [
            'nombre' => $this->string('nombre')->toString(),
            'preguntas' => $this->preguntas(),
            'opcion_campana' => is_string($campana) ? $campana : null,
        ];
    }

    /** @return list<array{id: int|null, texto: string, opciones: list<string>, principal: bool}> */
    private function preguntas(): array
    {
        /** @var list<array{id: int|null, texto: string, opciones: list<string>, principal: bool}> $preguntas */
        $preguntas = $this->input('preguntas', []);

        return $preguntas;
    }
}
