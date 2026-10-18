<?php

declare(strict_types=1);

namespace Database\Factories;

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
            'candidatos' => ['Ana Gómez', 'Beto Ruiz', 'En blanco', 'No sabe / No responde'],
            'problemas' => ['Empleo', 'Vías', 'Seguridad', 'Salud', 'Educación', 'Servicios públicos', 'Otro'],
            'candidato_propio' => null,
            'estado' => EstadoConsulta::Abierta,
            'creada_por' => Usuario::factory()->admin(),
        ];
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
