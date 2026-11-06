<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Actions\Consultas\GuardarPreguntas;
use App\Enums\EstadoConsulta;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Consulta> */
class ConsultaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => 'Sondeo de '.fake()->monthName(),
            'estado' => EstadoConsulta::Abierta,
            'creada_por' => Usuario::factory()->admin(),
        ];
    }

    /** Si la prueba no define sus preguntas, las de siempre: una principal y otra. */
    public function configure(): static
    {
        return $this->afterCreating(function (Consulta $consulta): void {
            if (! $consulta->preguntas()->exists()) {
                self::preguntasDe($consulta, [
                    'Si las elecciones fueran hoy, ¿por quién votaría?' => ['Ana Gómez', 'Beto Ruiz', 'En blanco', 'No sabe / No responde'],
                    '¿Cuál es el problema más importante del municipio?' => ['Empleo', 'Vías', 'Seguridad', 'Salud', 'Educación', 'Servicios públicos', 'Otro'],
                ]);
            }
        });
    }

    /**
     * Le pone preguntas a una consulta: `{texto: [opciones]}`, la primera es la principal si no se dice otra.
     *
     * @param  array<string, list<string>>  $preguntas
     */
    public static function preguntasDe(Consulta $consulta, array $preguntas, ?string $principal = null, ?string $campana = null): void
    {
        $principal ??= array_key_first($preguntas);
        $filas = [];

        foreach ($preguntas as $texto => $opciones) {
            $filas[] = ['id' => null, 'texto' => (string) $texto, 'opciones' => $opciones, 'principal' => $texto === $principal];
        }

        app(GuardarPreguntas::class)->handle($consulta, $filas, $campana);
    }

    public function cerrada(): static
    {
        return $this->state(fn () => ['estado' => EstadoConsulta::Cerrada, 'cerrada_en' => now()]);
    }

    public function conRespuestas(int $cantidad = 1): static
    {
        return $this->has(ConsultaRespuesta::factory()->count($cantidad), 'respuestas');
    }
}
