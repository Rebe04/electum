<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaPregunta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use App\Support\PreguntasConsulta;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** @extends Factory<ConsultaRespuesta> */
class ConsultaRespuestaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'consulta_id' => Consulta::factory(),
            'encuestador_id' => Usuario::factory()->encuestador(),
            'barrio_id' => Barrio::factory(),
            'firma' => '',
            'cliente_id' => (string) Str::uuid(),
            'capturada_en' => now(),
            'recibida_en' => now(),
        ];
    }

    /**
     * Toca una opción por pregunta: la de `$elegidas` (`{texto de la pregunta: texto de la opción}`) o la primera.
     *
     * @param  array<string, string>  $elegidas
     */
    public function responde(array $elegidas): static
    {
        return $this->afterCreating(function (ConsultaRespuesta $respuesta) use ($elegidas): void {
            self::llenar($respuesta, $elegidas);
        });
    }

    public function configure(): static
    {
        return $this->afterCreating(function (ConsultaRespuesta $respuesta): void {
            self::llenar($respuesta, []);
        });
    }

    /** @param  array<string, string>  $elegidas */
    private static function llenar(ConsultaRespuesta $respuesta, array $elegidas): void
    {
        $preguntas = ConsultaPregunta::query()->where('consulta_id', $respuesta->consulta_id)->with('opciones')->get();
        $valores = [];

        foreach ($preguntas as $pregunta) {
            $texto = $elegidas[$pregunta->texto] ?? null;
            $opcion = $texto === null ? $pregunta->opciones->first() : $pregunta->opciones->firstWhere('texto', $texto);
            $valores[$pregunta->id] = (int) $opcion?->id;
        }

        DB::table('consulta_respuesta_valores')->where('respuesta_id', $respuesta->id)->delete();
        DB::table('consulta_respuesta_valores')->insert(array_map(
            fn (int $pregunta, int $opcion): array => ['respuesta_id' => $respuesta->id, 'pregunta_id' => $pregunta, 'opcion_id' => $opcion],
            array_keys($valores),
            $valores,
        ));
        $respuesta->update(['firma' => PreguntasConsulta::firma($valores)]);
    }

    public function anulada(string $motivo = 'Consultas inventadas'): static
    {
        return $this->state(fn () => [
            'anulada' => true,
            'motivo_anulacion' => $motivo,
            'anulada_por' => Usuario::factory()->admin(),
        ]);
    }
}
