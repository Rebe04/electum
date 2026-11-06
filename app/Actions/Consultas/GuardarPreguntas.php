<?php

declare(strict_types=1);

namespace App\Actions\Consultas;

use App\Models\Consulta;
use App\Models\ConsultaOpcion;
use App\Models\ConsultaPregunta;

/**
 * Deja las preguntas y opciones de una consulta como las envió el formulario (RF-CON-03). Conserva
 * la fila de lo que sigue (una pregunta por su id, una opción por su texto), para que las respuestas
 * guardadas en un celular sin señal sigan valiendo. Quien llama revisa lo que dependa de las respuestas.
 */
final class GuardarPreguntas
{
    /** @param  list<array{id: int|null, texto: string, opciones: list<string>, principal: bool}>  $preguntas */
    public function handle(Consulta $consulta, array $preguntas, ?string $opcionCampana): void
    {
        $actuales = ConsultaPregunta::query()->where('consulta_id', $consulta->id)->get()->keyBy('id');
        $siguen = array_values(array_filter(array_column($preguntas, 'id')));

        // Las marcas son únicas por índice: se quitan antes de ponerlas donde quedan.
        ConsultaOpcion::query()->whereIn('pregunta_id', $actuales->keys())->update(['de_la_campana' => false]);
        ConsultaPregunta::query()->where('consulta_id', $consulta->id)->update(['principal' => false]);
        ConsultaPregunta::query()->where('consulta_id', $consulta->id)->whereNotIn('id', $siguen)->delete();

        foreach ($preguntas as $orden => $datos) {
            /** @var ConsultaPregunta $pregunta */
            $pregunta = $actuales->get($datos['id']) ?? new ConsultaPregunta(['consulta_id' => $consulta->id]);
            $pregunta->fill(['orden' => $orden, 'texto' => $datos['texto'], 'principal' => $datos['principal']])->save();
            $campana = $datos['principal'] ? $opcionCampana : null;

            ConsultaOpcion::query()->where('pregunta_id', $pregunta->id)->whereNotIn('texto', $datos['opciones'])->delete();

            foreach ($datos['opciones'] as $i => $texto) {
                ConsultaOpcion::query()->updateOrCreate(
                    ['pregunta_id' => $pregunta->id, 'texto' => $texto],
                    ['orden' => $i, 'de_la_campana' => $texto === $campana],
                );
            }
        }

        $consulta->unsetRelation('preguntas');
    }
}
