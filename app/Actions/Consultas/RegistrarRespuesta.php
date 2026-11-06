<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Enums\EstadoConsulta;
use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\ConsultaRevision;
use App\Models\Usuario;
use App\Support\PreguntasConsulta;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Guarda una respuesta anónima de una consulta (RF-CON-12). Si la consulta está cerrada o eliminada,
 * si el barrio no está asignado al encuestador en esa consulta (activo o no) o si las respuestas no
 * son una opción válida por cada pregunta, no se bota: queda por revisar (RF-CON-13), porque el
 * celular la borra al recibir la confirmación. La consulta queda bloqueada en modo compartido:
 * cerrarla, editar sus opciones o reasignar barrios espera a que termine. No se audita.
 */
final class RegistrarRespuesta
{
    /** Margen hacia el futuro y antigüedad máxima de la hora del celular. */
    private const int MINUTOS_FUTURO = 10;

    private const int DIAS_ATRAS = 15;

    /**
     * @param  array{consulta_id: int, barrio_id: int, cliente_id: string, capturada_en: mixed, respuestas: array<string, string>}  $datos
     * @return array{guardada: ConsultaRespuesta|ConsultaRevision, repetida: bool}
     *
     * @throws ValidationException si la consulta no existe
     */
    public function handle(Usuario $encuestador, array $datos): array
    {
        try {
            $guardada = DB::transaction(function () use ($encuestador, $datos): ConsultaRespuesta|ConsultaRevision {
                $consulta = Consulta::query()->withTrashed()->whereKey($datos['consulta_id'])->sharedLock()->first();

                if ($consulta === null) {
                    throw ValidationException::withMessages(['consulta_id' => __('consultas.consulta_cerrada')]);
                }

                $resuelta = PreguntasConsulta::resolver($consulta->preguntas()->with('opciones')->get(), $datos['respuestas']);
                $motivo = $this->motivo($consulta, $encuestador, $datos['barrio_id']) ?? $resuelta['error'];
                $comun = [
                    'consulta_id' => $consulta->id,
                    'encuestador_id' => $encuestador->id,
                    'cliente_id' => $datos['cliente_id'],
                    'capturada_en' => $this->captura($datos['capturada_en']),
                    'recibida_en' => now()->startOfSecond(),
                ];

                if ($motivo !== null) {
                    return ConsultaRevision::query()->create([
                        ...$comun,
                        'barrio_id' => Barrio::query()->whereKey($datos['barrio_id'])->exists() ? $datos['barrio_id'] : null,
                        'respuestas' => $datos['respuestas'],
                        'motivo' => mb_substr($motivo, 0, 300),
                    ]);
                }

                return ConsultaRespuesta::conValores([...$comun, 'barrio_id' => $datos['barrio_id']], $resuelta['valores']);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Dos envíos simultáneos con el mismo cliente_id: el segundo es un reintento.
            $previa = ConsultaRespuesta::query()->where('cliente_id', $datos['cliente_id'])->first()
                ?? ConsultaRevision::query()->where('cliente_id', $datos['cliente_id'])->first();

            if ($previa === null || $previa->encuestador_id !== $encuestador->id) {
                throw $e;
            }

            return ['guardada' => $previa, 'repetida' => true];
        }

        return ['guardada' => $guardada, 'repetida' => false];
    }

    /** Sus respuestas no anuladas en el barrio de esa respuesta, en esa consulta. */
    public function hechas(ConsultaRespuesta|ConsultaRevision $guardada): int
    {
        return ConsultaRespuesta::query()->validas()
            ->where('consulta_id', $guardada->consulta_id)
            ->where('encuestador_id', $guardada->encuestador_id)
            ->where('barrio_id', $guardada->barrio_id)
            ->count();
    }

    /** Por qué no se puede contar por la consulta o el barrio; null si no hay problema. */
    private function motivo(Consulta $consulta, Usuario $encuestador, int $barrio): ?string
    {
        if ($consulta->trashed() || $consulta->estado !== EstadoConsulta::Abierta) {
            return (string) __('consultas.consulta_cerrada');
        }

        $asignado = $consulta->asignaciones()
            ->where('encuestador_id', $encuestador->id)
            ->where('barrio_id', $barrio)
            ->exists();

        return $asignado ? null : (string) __('consultas.barrio_no_asignado');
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
