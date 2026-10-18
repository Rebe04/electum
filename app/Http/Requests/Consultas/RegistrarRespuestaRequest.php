<?php

declare(strict_types=1);

namespace App\Http\Requests\Consultas;

use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use App\Support\PreguntasConsulta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Respuesta de una consulta desde el celular del encuestador (RF-CON-12). Aquí se revisa la forma
 * del envío y la idempotencia: un reintento con el `cliente_id` de una respuesta suya ya guardada no
 * se vuelve a validar. Que la consulta esté abierta, el barrio asignado y cada respuesta entre las
 * opciones lo revisa la acción, bajo bloqueo de la consulta.
 */
final class RegistrarRespuestaRequest extends FormRequest
{
    private const string CLIENTE_ID = '/^[a-z0-9-]{8,64}$/';

    /** La respuesta ya guardada con este `cliente_id` (de quien sea); false si no hay. */
    private ConsultaRespuesta|false|null $previa = null;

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

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $reglas = ['cliente_id' => ['required', 'string', 'regex:'.self::CLIENTE_ID]];

        if ($this->repetida() !== null) {
            return $reglas;
        }

        $reglas['consulta_id'] = ['required', 'integer', 'min:1'];
        $reglas['barrio_id'] = ['required', 'integer', 'min:1'];

        // Una respuesta que falta llega vacía a la acción: así el orden de RF-CON-12 se respeta
        // (consulta abierta, barrio asignado y después cada respuesta).
        foreach (PreguntasConsulta::CAMPOS as $campo) {
            $reglas[$campo] = ['nullable', 'string', 'max:60'];
        }

        return $reglas;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $cerrada = (string) __('consultas.consulta_cerrada');
        $noAsignado = (string) __('consultas.barrio_no_asignado');
        $mensajes = [
            'consulta_id.required' => $cerrada, 'consulta_id.integer' => $cerrada, 'consulta_id.min' => $cerrada,
            'barrio_id.required' => $noAsignado, 'barrio_id.integer' => $noAsignado, 'barrio_id.min' => $noAsignado,
        ];

        foreach (PreguntasConsulta::CAMPOS as $campo) {
            $mensaje = (string) __('consultas.respuesta_invalida', ['pregunta' => PreguntasConsulta::corto($campo)]);
            $mensajes["{$campo}.string"] = $mensaje;
            $mensajes["{$campo}.max"] = $mensaje;
        }

        return $mensajes;
    }

    /**
     * Un `cliente_id` que ya usó otro encuestador no se toma como reintento.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $previa = $this->previa();

            if ($previa !== null && $previa->encuestador_id !== $this->encuestador()->id) {
                $validator->errors()->add('cliente_id', (string) __('consultas.cliente_ajeno'));
            }
        }];
    }

    /** Su respuesta ya guardada con el mismo `cliente_id` (reintento de la cola), o null. */
    public function repetida(): ?ConsultaRespuesta
    {
        $previa = $this->previa();

        return $previa !== null && $previa->encuestador_id === $this->encuestador()->id ? $previa : null;
    }

    /** @return array{consulta_id: int, barrio_id: int, cliente_id: string, capturada_en: mixed, respuestas: array<string, string>} */
    public function datos(): array
    {
        $respuestas = [];

        foreach (PreguntasConsulta::CAMPOS as $campo) {
            $respuestas[$campo] = $this->string($campo)->toString();
        }

        return [
            'consulta_id' => $this->integer('consulta_id'),
            'barrio_id' => $this->integer('barrio_id'),
            'cliente_id' => $this->string('cliente_id')->toString(),
            'capturada_en' => $this->input('capturada_en'),
            'respuestas' => $respuestas,
        ];
    }

    public function encuestador(): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $this->user();

        return $usuario;
    }

    private function previa(): ?ConsultaRespuesta
    {
        if ($this->previa === null) {
            $cliente = $this->input('cliente_id');
            $this->previa = (is_string($cliente) && preg_match(self::CLIENTE_ID, $cliente) === 1
                ? ConsultaRespuesta::query()->where('cliente_id', $cliente)->first()
                : null) ?? false;
        }

        return $this->previa === false ? null : $this->previa;
    }
}
