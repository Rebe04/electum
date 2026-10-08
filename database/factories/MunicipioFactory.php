<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Municipio;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Municipio> */
class MunicipioFactory extends Factory
{
    public function definition(): array
    {
        return [
            'departamento' => 'Meta',
            'nombre' => fake()->unique()->city(),
        ];
    }
}
