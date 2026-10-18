<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Enums\EstadoConsulta;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use App\Support\PreguntasConsulta;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Guarda una respuesta anónima de una consulta (RF-CON-12). Revisa, en este orden, que la
 * consulta exista y esté abierta, que el barrio esté asignado al encuestador en esa consulta (activo
 * o no) y que cada respuesta esté entre las opciones de su pregunta. La consulta queda bloqueada en
 * modo compartido: cerrarla, editar sus opciones o reasignar barrios espera a que termine. No se audita.
 */
final class RegistrarRespuesta
{
    /** Margen hacia el futuro y antigüedad máxima de la hora del celular. */
    private const int MINUTOS_FUTURO = 10;

    private const int DIAS_ATRAS = 15;

    /**
     * @param  array{consulta_id: int, barrio_id: int, cliente_id: string, capturada_en: mixed, respuestas: array<string, string>}  $datos
     * @return array{respuesta: ConsultaRespuesta, repetida: bool}
     *
     * @throws ValidationException
     */
    public function handle(Usuario $encuestador, array $datos): array
    {
        try {
            $respuesta = DB::transaction(function () use ($encuestador, $datos): ConsultaRespuesta {
                $consulta = Consulta::query()->whereKey($datos['consulta_id'])->sharedLock()->first();

                if ($consulta === null || $consulta->estado !== EstadoConsulta::Abierta) {
                    throw ValidationException::withMessages(['consulta_id' => __('consultas.consulta_cerrada')]);
                }

                $asignado = $consulta->asignaciones()
                    ->where('encuestador_id', $encuestador->id)
                    ->where('barrio_id', $datos['barrio_id'])
                    ->exists();

                if (! $asignado) {
                    throw ValidationException::withMessages(['barrio_id' => __('consultas.barrio_no_asignado')]);
                }

                $errores = [];

                foreach (PreguntasConsulta::CAMPOS as $campo) {
                    if (! in_array($datos['respuestas'][$campo], PreguntasConsulta::opciones($consulta, $campo), true)) {
                        $errores[$campo] = __('consultas.respuesta_invalida', ['pregunta' => PreguntasConsulta::corto($campo)]);
                    }
                }

                if ($errores !== []) {
                    throw ValidationException::withMessages($errores);
                }

                return ConsultaRespuesta::query()->create([
                    ...$datos['respuestas'],
                    'consulta_id' => $consulta->id,
                    'encuestador_id' => $encuestador->id,
                    'barrio_id' => $datos['barrio_id'],
                    'cliente_id' => $datos['cliente_id'],
                    'capturada_en' => $this->captura($datos['capturada_en']),
                    'recibida_en' => now()->startOfSecond(),
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Dos envíos simultáneos con el mismo cliente_id: el segundo es un reintento.
            $previa = ConsultaRespuesta::query()->where('cliente_id', $datos['cliente_id'])->first();

            if ($previa === null || $previa->encuestador_id !== $encuestador->id) {
                throw $e;
            }

            return ['respuesta' => $previa, 'repetida' => true];
        }

        return ['respuesta' => $respuesta, 'repetida' => false];
    }

    /** Sus respuestas no anuladas en el barrio de esa respuesta, en esa consulta. */
    public function hechas(ConsultaRespuesta $respuesta): int
    {
        return ConsultaRespuesta::query()->validas()
            ->where('consulta_id', $respuesta->consulta_id)
            ->where('encuestador_id', $respuesta->encuestador_id)
            ->where('barrio_id', $respuesta->barrio_id)
            ->count();
    }

    /** La hora del celular; si no es creíble, la del servidor. Las columnas guardan segundos: se trunca. */
    private function captura(mixed $valor): CarbonImmutable
    {
        $ahora = CarbonImmutable::now();

        if (! is_string($valor) || trim($valor) === '') {
            return $ahora->startOfSecond();
        }

        try {
            $hora = CarbonImmutable::parse($valor);
        } catch (Throwable) {
            return $ahora->startOfSecond();
        }

        if ($hora->greaterThan($ahora->addMinutes(self::MINUTOS_FUTURO)) || $hora->lessThan($ahora->subDays(self::DIAS_ATRAS))) {
            return $ahora->startOfSecond();
        }

        return $hora->startOfSecond();
    }
}
