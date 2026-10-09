<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Barrio;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Barrio> */
class BarrioFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => 'Barrio '.fake()->unique()->lastName(),
            'activo' => true,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
