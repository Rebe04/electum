<?php

declare(strict_types=1);

namespace App\Http\Requests\Consultas;

use App\Support\Normalizador;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Crear o editar una consulta (RF-CON-03): nombre, candidatos y problemas (2 a 15 opciones de
 * hasta 60 caracteres, sin repetir) y el candidato de la campaña, que debe estar entre los
 * candidatos. Lo que depende de las respuestas ya guardadas lo revisa la acción, bajo bloqueo.
 */
final class GuardarConsultaRequest extends FormRequest
{
    private const array LISTAS = ['candidatos', 'problemas'];

    public function authorize(): bool
    {
        return true;
    }

    /** RN-08 en cada opción; las líneas vacías no son opciones. */
    protected function prepareForValidation(): void
    {
        $opciones = function (mixed $valor): mixed {
            if (! is_array($valor)) {
                return $valor;
            }

            return array_values(array_filter(
                array_map(fn (mixed $o): string => Str::squish(Normalizador::cadena($o)), $valor),
                fn (string $o): bool => $o !== '',
            ));
        };
        $propio = Str::squish(Normalizador::cadena($this->input('candidato_propio')));

        $this->merge([
            'nombre' => Str::squish(Normalizador::cadena($this->input('nombre'))),
            'candidatos' => $opciones($this->input('candidatos')),
            'problemas' => $opciones($this->input('problemas')),
            'candidato_propio' => $propio === '' ? null : $propio,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $candidatos = $this->input('candidatos');

        return [
            'nombre' => ['required', 'string', 'max:80'],
            'candidatos' => ['present', 'array', 'min:2', 'max:15'],
            'candidatos.*' => ['string', 'max:60'],
            'problemas' => ['present', 'array', 'min:2', 'max:15'],
            'problemas.*' => ['string', 'max:60'],
            'candidato_propio' => ['nullable', 'string', Rule::in(is_array($candidatos) ? $candidatos : [])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $mensajes = ['candidato_propio.in' => __('consultas.propio_fuera')];

        foreach (self::LISTAS as $lista) {
            $nombre = ['lista' => __("consultas.listas.{$lista}")];
            $mensajes["{$lista}.present"] = __('consultas.min_opciones', $nombre);
            $mensajes["{$lista}.array"] = __('consultas.min_opciones', $nombre);
            $mensajes["{$lista}.min"] = __('consultas.min_opciones', $nombre);
            $mensajes["{$lista}.max"] = __('consultas.max_opciones', $nombre);
            $mensajes["{$lista}.*.string"] = __('consultas.opcion_larga', $nombre);
            $mensajes["{$lista}.*.max"] = __('consultas.opcion_larga', $nombre);
        }

        return $mensajes;
    }

    /**
     * Opciones repetidas sin distinguir mayúsculas y "Ninguna", que la segunda pregunta ya agrega.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (self::LISTAS as $lista) {
                if ($validator->errors()->has($lista)) {
                    continue;
                }

                $vistas = [];

                foreach ($this->opciones($lista) as $opcion) {
                    $clave = mb_strtolower($opcion);

                    if (isset($vistas[$clave])) {
                        $validator->errors()->add($lista, __('consultas.opcion_repetida', ['opcion' => $opcion, 'lista' => __("consultas.listas.{$lista}")]));

                        break;
                    }

                    $vistas[$clave] = true;
                }
            }

            if (in_array('ninguna', array_map(mb_strtolower(...), $this->opciones('candidatos')), true)) {
                $validator->errors()->add('candidatos', __('consultas.ninguna_reservada'));
            }
        }];
    }

    /** @return array{nombre: string, candidatos: list<string>, problemas: list<string>, candidato_propio: string|null} */
    public function datos(): array
    {
        $propio = $this->validated('candidato_propio');

        return [
            'nombre' => $this->string('nombre')->toString(),
            'candidatos' => $this->opciones('candidatos'),
            'problemas' => $this->opciones('problemas'),
            'candidato_propio' => is_string($propio) ? $propio : null,
        ];
    }

    /** @return list<string> */
    private function opciones(string $lista): array
    {
        $valor = $this->input($lista);

        return is_array($valor) ? array_values(array_filter($valor, is_string(...))) : [];
    }
}
