<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Municipio;
use App\Models\Puesto;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Puesto> */
class PuestoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => 'I.E. '.fake()->unique()->lastName(),
            'municipio_id' => Municipio::factory(),
            'mesas' => 10,
            'activo' => true,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
