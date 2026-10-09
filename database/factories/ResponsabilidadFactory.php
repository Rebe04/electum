<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Responsabilidad;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Responsabilidad> */
class ResponsabilidadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => 'Testigo '.fake()->unique()->word(),
            'activo' => true,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
