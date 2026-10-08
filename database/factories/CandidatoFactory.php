<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Candidato;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Candidato> */
class CandidatoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->name(),
            'orden' => fake()->unique()->numberBetween(1, 1000),
            'activo' => true,
        ];
    }
}
