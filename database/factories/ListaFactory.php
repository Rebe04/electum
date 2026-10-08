<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TipoLista;
use App\Models\Lista;
use App\Models\Municipio;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Lista> */
class ListaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tipo' => TipoLista::Barrio,
            'nombre' => 'Barrio '.fake()->unique()->lastName(),
            'municipio_id' => null,
            'mesas' => null,
            'activo' => true,
        ];
    }

    public function puesto(?int $mesas = 10): static
    {
        return $this->state(fn () => [
            'tipo' => TipoLista::Puesto,
            'nombre' => 'I.E. '.fake()->unique()->lastName(),
            'municipio_id' => Municipio::factory(),
            'mesas' => $mesas,
        ]);
    }

    public function barrio(): static
    {
        return $this->state(fn () => ['tipo' => TipoLista::Barrio]);
    }

    public function responsabilidad(): static
    {
        return $this->state(fn () => [
            'tipo' => TipoLista::Responsabilidad,
            'nombre' => 'Testigo '.fake()->unique()->word(),
        ]);
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
